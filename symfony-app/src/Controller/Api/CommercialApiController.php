<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\DTO\Api\CreateCustomerRequest;
use App\Entity\Customer;
use App\Entity\Service;
use App\Entity\Ticket;
use App\Entity\TicketServiceItem;
use App\Repository\CustomerRepository;
use App\Repository\ServiceRepository;
use App\Security\Voter\TicketVoter;
use App\Service\ProfitabilityService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\Pagination\Paginator;
use FOS\RestBundle\Controller\AbstractFOSRestController;
use OpenApi\Attributes as OA;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api')]
#[IsGranted('ROLE_MANAGER')]
#[OA\Tag(name: 'Commercial')]
final class CommercialApiController extends AbstractFOSRestController
{
    // Получение списка клиентов
    #[Route(
        '/customers',
        name: 'api_customers_index',
        methods: ['GET']
    )]
    #[OA\Parameter(
        name: 'search',
        in: 'query',
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\Parameter(
        name: 'status',
        in: 'query',
        schema: new OA\Schema(
            type: 'string',
            enum: ['all', 'active', 'inactive']
        )
    )]
    #[OA\Parameter(
        name: 'page',
        in: 'query',
        schema: new OA\Schema(
            type: 'integer',
            default: 1,
            minimum: 1,
            maximum: 100000
        )
    )]
    #[OA\Response(response: 200, description: 'Список клиентов с пагинацией')]
    #[OA\Response(response: 400, description: 'Некорректные параметры')]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав')]
    public function customers(
        Request $request,
        CustomerRepository $repository
    ): Response {
        [$search, $status, $page] =
            $this->catalogQuery($request);

        $items = $repository->findForCatalog(
            $search,
            $status,
            $page
        );

        return $this->listResponse(
            $items,
            $page,
            fn(Customer $customer): array =>
            $this->customerData($customer)
        );
    }

    // Создание клиента
    #[Route(
        '/customers',
        name: 'api_customers_create',
        methods: ['POST']
    )]
    #[OA\Parameter(
        name: 'X-CSRF-TOKEN',
        in: 'header',
        required: true,
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['name'],
            properties: [
                new OA\Property(
                    property: 'name',
                    type: 'string',
                    example: 'Иван Иванов'
                ),
                new OA\Property(
                    property: 'companyName',
                    type: 'string',
                    example: 'ООО ТехноПлюс'
                ),
                new OA\Property(
                    property: 'email',
                    type: 'string',
                    example: 'client@example.com'
                ),
                new OA\Property(
                    property: 'phone',
                    type: 'string',
                    example: '+79991234567'
                ),
            ],
            type: 'object'
        )
    )]
    #[OA\Response(response: 201, description: 'Клиент создан')]
    #[OA\Response(response: 400, description: 'Ошибка валидации')]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав или неверный CSRF')]
    #[OA\Response(response: 415, description: 'Неподдерживаемый Content-Type')]
    public function createCustomer(
        Request $request,
        #[MapRequestPayload(
            acceptFormat: 'json',
            serializationContext: [
                'allow_extra_attributes' => false
            ],
            validationFailedStatusCode: Response::HTTP_BAD_REQUEST
        )]
        CreateCustomerRequest $data,
        EntityManagerInterface $em
    ): Response {
        if (!$this->isCsrfTokenValid(
            'api_write',
            $request->headers->get('X-CSRF-TOKEN', '')
        )) {
            throw $this->createAccessDeniedException(
                'Недействительный CSRF-токен.'
            );
        }

        $customer = new Customer();

        $customer
            ->setName($data->name ?? '')
            ->setCompanyName($data->companyName)
            ->setEmail($data->email)
            ->setPhone($data->phone);

        $em->persist($customer);
        $em->flush();

        return $this->handleView(
            $this->view(
                $this->customerData($customer),
                Response::HTTP_CREATED,
                [
                    'Location' => $this->generateUrl(
                        'api_customers_show',
                        ['id' => $customer->getId()]
                    ),
                ]
            )
        );
    }

    // Получение одного клиента
    #[Route(
        '/customers/{id}',
        name: 'api_customers_show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[OA\Response(response: 200, description: 'Информация о клиенте')]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав')]
    #[OA\Response(response: 404, description: 'Клиент не найден')]
    public function showCustomer(
        #[MapEntity(id: 'id')] Customer $customer
    ): Response {
        return $this->handleView(
            $this->view($this->customerData($customer))
        );
    }

    // Получение каталога IT-услуг
    #[Route(
        '/services',
        name: 'api_services_index',
        methods: ['GET']
    )]
    #[OA\Parameter(
        name: 'search',
        in: 'query',
        schema: new OA\Schema(type: 'string')
    )]
    #[OA\Parameter(
        name: 'status',
        in: 'query',
        schema: new OA\Schema(
            type: 'string',
            enum: ['all', 'active', 'inactive']
        )
    )]
    #[OA\Parameter(
        name: 'page',
        in: 'query',
        schema: new OA\Schema(
            type: 'integer',
            default: 1,
            minimum: 1,
            maximum: 100000
        )
    )]
    #[OA\Response(response: 200, description: 'Каталог IT-услуг с пагинацией')]
    #[OA\Response(response: 400, description: 'Некорректные параметры')]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав')]
    public function services(
        Request $request,
        ServiceRepository $repository
    ): Response {
        [$search, $status, $page] =
            $this->catalogQuery($request);

        $items = $repository->findForCatalog(
            $search,
            $status,
            $page
        );

        return $this->listResponse(
            $items,
            $page,
            fn(Service $service): array =>
            $this->serviceData($service)
        );
    }

    // Получение отдельной услуги
    #[Route(
        '/services/{id}',
        name: 'api_services_show',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[OA\Response(response: 200, description: 'Информация об услуге')]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав')]
    #[OA\Response(response: 404, description: 'Услуга не найдена')]
    public function showService(
        #[MapEntity(id: 'id')] Service $service
    ): Response {
        return $this->handleView(
            $this->view($this->serviceData($service))
        );
    }

    // Получение коммерческих параметров заявки
    #[Route(
        '/tickets/{id}/commercial',
        name: 'api_tickets_commercial',
        requirements: ['id' => '\d+'],
        methods: ['GET']
    )]
    #[OA\Response(
        response: 200,
        description: 'Позиции услуг и финансовые показатели в копейках'
    )]
    #[OA\Response(response: 401, description: 'Требуется авторизация')]
    #[OA\Response(response: 403, description: 'Недостаточно прав')]
    #[OA\Response(response: 404, description: 'Заявка не найдена')]
    #[OA\Response(response: 409, description: 'Заявка не является коммерческой')]
    public function commercialTicket(
        #[MapEntity(id: 'id')] Ticket $ticket,
        EntityManagerInterface $em,
        ProfitabilityService $profitability
    ): Response {
        $this->denyAccessUnlessGranted(
            TicketVoter::VIEW,
            $ticket
        );

        if (!$ticket->isCommercial()) {
            return $this->handleView(
                $this->view([
                    'title' => 'Заявка не является коммерческой.',
                    'status' => 409,
                ], Response::HTTP_CONFLICT, [
                    'Content-Type' => 'application/problem+json',
                ])
            );
        }

        $items = $em->getRepository(TicketServiceItem::class)
            ->findBy(
                ['ticket' => $ticket],
                ['id' => 'ASC']
            );

        $data = [
            'id' => $ticket->getId(),
            'title' => $ticket->getTitle(),
            'type' => $ticket->getType(),
            'status' => $ticket->getStatus()->getName(),
            'customer' => $ticket->getCustomer()
                ? $this->customerData($ticket->getCustomer())
                : null,
            'currency' => 'RUB',
            'moneyUnit' => 'kopeck',
            'items' => array_map(
                static fn(TicketServiceItem $item): array => [
                    'id' => $item->getId(),
                    'serviceId' => $item->getService()->getId(),
                    'serviceName' => $item->getServiceName(),
                    'quantity' => $item->getQuantity(),
                    'unitPrice' => $item->getUnitPrice(),
                    'unitCost' => $item->getUnitCost(),
                    'subtotal' => $item->getSubtotal(),
                    'totalCost' => $item->getTotalCost(),
                ],
                $items
            ),
            'totals' => $profitability->calculateTicket(
                $items,
                $ticket->getDiscountPercent()
            ),
        ];

        return $this->handleView(
            $this->view($data)
        );
    }

    // Разрешённые параметры поиска и пагинации
    private function catalogQuery(Request $request): array
    {
        $search = trim(
            $request->query->getString('search')
        );

        $status = $request->query->getString(
            'status',
            'all'
        );

        $page = $request->query->getInt('page', 1);

        if (
            mb_strlen($search) > 150
            || $page < 1
            || $page > 100000
            || !in_array(
                $status,
                ['all', 'active', 'inactive'],
                true
            )
        ) {
            throw new BadRequestHttpException(
                'Некорректные параметры запроса.'
            );
        }

        return [$search, $status, $page];
    }

    // Общий формат списков из лабораторной №8
    private function listResponse(
        Paginator $items,
        int $page,
        callable $mapper
    ): Response {
        $data = [];

        foreach ($items as $item) {
            $data[] = $mapper($item);
        }

        return $this->handleView(
            $this->view([
                'data' => $data,
                'meta' => [
                    'page' => $page,
                    'limit' => 20,
                    'total' => count($items),
                ],
            ])
        );
    }

    // Явно определяем доступные поля API
    private function customerData(Customer $customer): array
    {
        return [
            'id' => $customer->getId(),
            'name' => $customer->getName(),
            'companyName' => $customer->getCompanyName(),
            'email' => $customer->getEmail(),
            'phone' => $customer->getPhone(),
            'isActive' => $customer->isActive(),
            'createdAt' => $customer->getCreatedAt()->format(DATE_ATOM),
        ];
    }

    private function serviceData(Service $service): array
    {
        return [
            'id' => $service->getId(),
            'name' => $service->getName(),
            'description' => $service->getDescription(),
            'price' => $service->getPrice(),
            'cost' => $service->getCost(),
            'currency' => 'RUB',
            'moneyUnit' => 'kopeck',
            'isActive' => $service->isActive(),
            'createdAt' => $service->getCreatedAt()->format(DATE_ATOM),
        ];
    }
}
