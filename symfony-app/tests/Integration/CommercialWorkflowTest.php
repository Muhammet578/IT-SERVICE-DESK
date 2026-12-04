<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Category;
use App\Entity\Customer;
use App\Entity\Priority;
use App\Entity\Service;
use App\Entity\Status;
use App\Entity\Ticket;
use App\Entity\TicketServiceItem;
use App\Entity\TicketStatusHistory;
use App\Entity\TicketWorkLog;
use App\Entity\User;
use App\Service\ManagementDashboardService;
use App\Service\TicketService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class CommercialWorkflowTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel();

        $this->em = self::getContainer()->get(
            EntityManagerInterface::class
        );

        $connection = $this->em->getConnection();

        // Защита от случайного запуска на рабочей БД
        $database = (string) $connection->fetchOne(
            'SELECT DATABASE()'
        );

        self::assertStringContainsString(
            'test',
            strtolower($database),
            'Интеграционные тесты требуют отдельную тестовую БД.'
        );

        // Изолируем изменения каждого теста
        $connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->em)) {
            $connection = $this->em->getConnection();

            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }

            $this->em->clear();
        }

        parent::tearDown();
    }

    // 1. Сохранение клиента в базе данных
    public function testCustomerPersistence(): void
    {
        $customer = $this->createCustomer();
        $id = $customer->getId();

        $this->em->clear();

        $saved = $this->em->find(Customer::class, $id);

        self::assertInstanceOf(Customer::class, $saved);
        self::assertSame('Тестовый клиент', $saved->getName());
        self::assertTrue($saved->isActive());
    }

    // 2. Сохранение цены и себестоимости услуги
    public function testServicePersistence(): void
    {
        $service = $this->createService();
        $id = $service->getId();

        $this->em->clear();

        $saved = $this->em->find(Service::class, $id);

        self::assertInstanceOf(Service::class, $saved);
        self::assertSame(800000, $saved->getPrice());
        self::assertSame(300000, $saved->getCost());
    }

    // 3. Связь коммерческой заявки с клиентом
    public function testCommercialTicketCustomerRelation(): void
    {
        $customer = $this->createCustomer();
        $ticket = $this->createTicket();

        $ticket->configureCommercial($customer, 10);

        $this->em->flush();

        $ticketId = $ticket->getId();
        $customerId = $customer->getId();

        $this->em->clear();

        $saved = $this->em->find(Ticket::class, $ticketId);

        self::assertInstanceOf(Ticket::class, $saved);
        self::assertTrue($saved->isCommercial());
        self::assertSame(10, $saved->getDiscountPercent());

        self::assertSame(
            $customerId,
            $saved->getCustomer()->getId()
        );
    }

    // 4. Историческая цена не меняется вместе с каталогом
    public function testHistoricalServicePricePersistence(): void
    {
        $customer = $this->createCustomer();
        $service = $this->createService();
        $ticket = $this->createTicket();

        $ticket->configureCommercial($customer, 10);

        $item = new TicketServiceItem($ticket, $service, 2);

        $this->em->persist($item);
        $this->em->flush();

        $service->setPrice(1200000);
        $service->setCost(500000);

        $this->em->flush();

        $itemId = $item->getId();

        $this->em->clear();

        $saved = $this->em->find(
            TicketServiceItem::class,
            $itemId
        );

        self::assertInstanceOf(TicketServiceItem::class, $saved);
        self::assertSame(800000, $saved->getUnitPrice());
        self::assertSame(300000, $saved->getUnitCost());
        self::assertSame(1600000, $saved->getSubtotal());
        self::assertSame(600000, $saved->getTotalCost());
    }

    // 5. Автоматическое сохранение истории статуса
    public function testStatusHistoryPersistence(): void
    {
        $ticket = $this->createTicket();
        $actor = $ticket->getCreatedBy();

        $this->ticketService()->changeStatus(
            $ticket,
            $this->findStatus('В работе'),
            $actor
        );

        $ticketId = $ticket->getId();
        $actorId = $actor->getId();

        $this->em->clear();

        $savedTicket = $this->em->find(
            Ticket::class,
            $ticketId
        );

        $history = $this->em
            ->getRepository(TicketStatusHistory::class)
            ->findOneBy(['ticket' => $savedTicket]);

        self::assertInstanceOf(TicketStatusHistory::class, $history);
        self::assertSame('Новая', $history->getOldStatus());
        self::assertSame('В работе', $history->getNewStatus());

        self::assertSame(
            $actorId,
            $history->getChangedBy()->getId()
        );

        self::assertSame(
            'В работе',
            $savedTicket->getStatus()->getName()
        );
    }

    // 6. Повторный статус не создаёт лишнюю историю
    public function testSameStatusDoesNotCreateHistory(): void
    {
        $ticket = $this->createTicket();

        $this->ticketService()->changeStatus(
            $ticket,
            $this->findStatus('Новая'),
            $ticket->getCreatedBy()
        );

        $count = $this->em
            ->getRepository(TicketStatusHistory::class)
            ->count(['ticket' => $ticket]);

        self::assertSame(0, $count);
    }

    // 7. Запрещённый переход не сохраняет историю
    public function testInvalidTransitionDoesNotCreateHistory(): void
    {
        $ticket = $this->createTicket();

        $this->expectException(\DomainException::class);

        try {
            $this->ticketService()->changeStatus(
                $ticket,
                $this->findStatus('Закрыта'),
                $ticket->getCreatedBy()
            );
        } finally {
            $count = $this->em
                ->getRepository(TicketStatusHistory::class)
                ->count(['ticket' => $ticket]);

            self::assertSame(0, $count);

            self::assertSame(
                'Новая',
                $ticket->getStatus()->getName()
            );
        }
    }

    // 8. Сохранение трудозатрат специалиста
    public function testWorkLogPersistence(): void
    {
        $ticket = $this->createTicket();

        $log = new TicketWorkLog(
            $ticket,
            $ticket->getCreatedBy(),
            'Настройка оборудования',
            90
        );

        $this->em->persist($log);
        $this->em->flush();

        $id = $log->getId();

        $this->em->clear();

        $saved = $this->em->find(TicketWorkLog::class, $id);

        self::assertInstanceOf(TicketWorkLog::class, $saved);
        self::assertSame(90, $saved->getDurationMinutes());

        self::assertSame(
            'Настройка оборудования',
            $saved->getDescription()
        );
    }

    // 9. Коммерческую заявку без услуг нельзя закрывать
    public function testCannotCloseCommercialTicketWithoutItems(): void
    {
        $customer = $this->createCustomer();
        $ticket = $this->createTicket('Решена');

        $ticket->configureCommercial($customer);

        $this->em->flush();

        $this->expectException(\DomainException::class);

        $this->expectExceptionMessage(
            'Нельзя закрыть коммерческую заявку без услуг.'
        );

        $this->ticketService()->changeStatus(
            $ticket,
            $this->findStatus('Закрыта'),
            $ticket->getCreatedBy()
        );
    }

    // 10. Dashboard учитывает только закрытые коммерческие заявки
    public function testDashboardFinancialAggregation(): void
    {
        $dashboard = self::getContainer()->get(
            ManagementDashboardService::class
        );

        $from = new \DateTimeImmutable('today');
        $to = $from->modify('+1 day');

        $before = $dashboard->getStatistics($from, $to);

        $customer = $this->createCustomer();
        $service = $this->createService();

        $ticket = $this->createTicket('Решена');
        $ticket->configureCommercial($customer, 10);

        $item = new TicketServiceItem(
            $ticket,
            $service,
            2
        );

        $this->em->persist($item);
        $this->em->flush();

        // Незакрытая заявка не увеличивает выручку
        $pending = $dashboard->getStatistics($from, $to);

        self::assertSame(
            $before['revenue'],
            $pending['revenue']
        );

        // Закрываем заявку через бизнес-сервис
        $this->ticketService()->changeStatus(
            $ticket,
            $this->findStatus('Закрыта'),
            $ticket->getCreatedBy()
        );

        $after = $dashboard->getStatistics($from, $to);

        self::assertSame(
            $before['revenue'] + 1440000,
            $after['revenue']
        );

        self::assertSame(
            $before['cost'] + 600000,
            $after['cost']
        );

        self::assertSame(
            $before['grossProfit'] + 840000,
            $after['grossProfit']
        );

        self::assertSame(
            $before['completedCommercial'] + 1,
            $after['completedCommercial']
        );
    }

    // Вспомогательные методы создания тестовых данных

    private function createCustomer(): Customer
    {
        $customer = new Customer();
        $customer->setName('Тестовый клиент');

        $this->em->persist($customer);
        $this->em->flush();

        return $customer;
    }

    private function createService(): Service
    {
        $service = new Service();

        $service->setName('Настройка сервера');
        $service->setPrice(800000);
        $service->setCost(300000);

        $this->em->persist($service);
        $this->em->flush();

        return $service;
    }

    private function createTicket(
        string $status = 'Новая'
    ): Ticket {
        $user = $this->em
            ->getRepository(User::class)
            ->findOneBy([]);

        $category = $this->em
            ->getRepository(Category::class)
            ->findOneBy([]);

        $priority = $this->em
            ->getRepository(Priority::class)
            ->findOneBy([]);

        self::assertInstanceOf(User::class, $user);
        self::assertInstanceOf(Category::class, $category);
        self::assertInstanceOf(Priority::class, $priority);

        $ticket = new Ticket();

        $ticket->setTitle('Интеграционная тестовая заявка');
        $ticket->setDescription('Проверка бизнес-логики');
        $ticket->setCreatedBy($user);
        $ticket->setCategory($category);
        $ticket->setPriority($priority);
        $ticket->setStatus($this->findStatus($status));

        $this->em->persist($ticket);
        $this->em->flush();

        return $ticket;
    }

    private function findStatus(string $name): Status
    {
        $status = $this->em
            ->getRepository(Status::class)
            ->findOneBy(['name' => $name]);

        self::assertInstanceOf(Status::class, $status);

        return $status;
    }

    private function ticketService(): TicketService
    {
        return self::getContainer()->get(
            TicketService::class
        );
    }
}
