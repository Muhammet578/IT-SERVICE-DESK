'use strict';

// Получаем формы поиска и создания заявки.
const searchForm = document.querySelector('#search-form');
const createForm = document.querySelector('#create-form');

// Получаем кнопки отправки форм.
const searchButton = searchForm.querySelector('button[type="submit"]');
const createButton = createForm.querySelector('button[type="submit"]');

// Получаем элементы для отображения результатов.
const ticketList = document.querySelector('#ticket-list');
const ticketCount = document.querySelector('#ticket-count');
const listMessage = document.querySelector('#list-message');
const createMessage = document.querySelector('#create-message');

// Отображаем информационные сообщения и ошибки.
function showMessage(element, message, isError = false) {
    element.textContent = message;
    element.classList.toggle('text-danger', isError);
}

// Проверяем HTTP-ответ и преобразуем JSON.
async function readApiResponse(response) {
    if (response.redirected) {
        throw new Error('Войдите в систему и обновите страницу.');
    }

    if (response.status >= 500) {
        throw new Error(`Ошибка сервера: HTTP ${response.status}`);
    }

    if (response.status === 204) {
        return null;
    }

    const contentType = response.headers.get('Content-Type') ?? '';

    // Проверяем формат ответа.
    if (
        !contentType.includes('application/json') &&
        !contentType.includes('application/problem+json')
    ) {
        throw new Error(`Ожидался JSON. HTTP ${response.status}`);
    }

    const data = await response.json();

    // Обрабатываем HTTP-ошибки.
    if (!response.ok) {
        const detail = data?.detail ?? 'Запрос отклонён сервером';

        throw new Error(`HTTP ${response.status}: ${detail}`);
    }

    return data;
}

// Отображаем полученные заявки в HTML-таблице.
function renderTickets(tickets) {
    ticketList.replaceChildren();

    for (const ticket of tickets) {
        const row = document.createElement('tr');

        const values = [
            `#${ticket.id}`,
            ticket.title,
            ticket.category.name,
            ticket.status.name,
            ticket.priority.name
        ];

        for (const value of values) {
            const cell = document.createElement('td');

            // Безопасно вставляем пользовательские данные.
            cell.textContent = value;

            row.append(cell);
        }

        ticketList.append(row);
    }

    ticketCount.textContent = tickets.length;
}

// Получение заявок через REST API.
async function loadTickets() {
    // Защита от повторной отправки запроса.
    if (searchButton.disabled) {
        return;
    }

    searchButton.disabled = true;

    try {
        ticketList.replaceChildren();
        ticketCount.textContent = '0';

        showMessage(listMessage, 'Загрузка заявок...');

        const fields = new FormData(searchForm);

        const query = new URLSearchParams({
            search: String(fields.get('search') ?? '').trim(),
            page: '1',
            limit: '10'
        });

        const response = await fetch(`${searchForm.action}?${query}`, {
            method: 'GET',
            headers: {
                Accept: 'application/json'
            },
            credentials: 'same-origin'
        });

        const data = await readApiResponse(response);

        // Проверяем структуру ответа.
        if (!data || !Array.isArray(data.data) || !data.meta) {
            throw new Error('Некорректный формат ответа API.');
        }

        renderTickets(data.data);

        if (data.data.length === 0) {
            showMessage(listMessage, 'Заявки не найдены.');
        } else {
            showMessage(
                listMessage,
                `Показано заявок: ${data.data.length} из ${data.meta.total}`
            );
        }

    } catch (error) {
        showMessage(
            listMessage,
            error instanceof Error ? error.message : 'Ошибка сети.',
            true
        );

    } finally {
        // Разблокируем кнопку независимо от результата.
        searchButton.disabled = false;
    }
}

// Создание заявки через REST API.
async function createTicket() {
    if (createButton.disabled || !createForm.reportValidity()) {
        return;
    }

    createButton.disabled = true;

    try {
        showMessage(createMessage, 'Создание заявки...');

        const fields = new FormData(createForm);

        // Формируем объект в соответствии с API DTO.
        const payload = {
            title: String(fields.get('title') ?? '').trim(),
            description: String(fields.get('description') ?? '').trim(),
            categoryId: Number(fields.get('categoryId')),
            priorityId: Number(fields.get('priorityId'))
        };

        const response = await fetch(createForm.action, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': createForm.dataset.csrfToken
            },
            body: JSON.stringify(payload)
        });

        const data = await readApiResponse(response);

        // Очищаем форму после успешного создания.
        createForm.reset();

        showMessage(
            createMessage,
            `Заявка #${data.id} успешно создана.`
        );

        // Обновляем список заявок.
        await loadTickets();

    } catch (error) {
        showMessage(
            createMessage,
            error instanceof Error ? error.message : 'Ошибка сети.',
            true
        );

    } finally {
        createButton.disabled = false;
    }
}

// Перехватываем отправку формы поиска.
searchForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    await loadTickets();
});

// Активируем кнопку после подключения обработчика.
searchButton.disabled = false;

// Перехватываем отправку формы создания заявки.
createForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    await createTicket();
});

// Активируем кнопку создания заявки.
createButton.disabled = false;