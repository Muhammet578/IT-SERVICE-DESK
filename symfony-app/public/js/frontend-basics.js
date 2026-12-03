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

// Отображаем полученные заявки в HTML-таблице.
function renderTickets(tickets) {
    // Удаляем предыдущие результаты.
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

            cell.textContent = value;

            row.append(cell);
        }

        ticketList.append(row);
    }

    ticketCount.textContent = tickets.length;
}

// Получение заявок через REST API.
async function loadTickets() {
    // Получаем значения полей формы.
    const fields = new FormData(searchForm);

    // Формируем параметры GET-запроса.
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

    const data = await response.json();

    // Отображаем полученные заявки в таблице.
    renderTickets(data.data);

    // Показываем количество найденных заявок.
    listMessage.textContent = `Показано заявок: ${data.data.length} из ${data.meta.total}`;
}

// Перехватываем отправку формы поиска.
searchForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    await loadTickets();
});

// Разрешаем отправку формы после подключения обработчика.
searchButton.disabled = false;

