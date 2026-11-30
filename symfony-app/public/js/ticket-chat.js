document.addEventListener('DOMContentLoaded', () => {

    const chat = document.getElementById('ticket-chat');

    if (!chat) {
        return;
    }

    const messages = document.getElementById('chat-messages');
    const connection = document.getElementById('chat-connection');
    const form = document.getElementById('chat-form');
    const content = form.querySelector('textarea');
    const submit = document.getElementById('chat-submit');
    const errorBox = document.getElementById('chat-error');
    const formContainer = document.getElementById('chat-form-container');
    const readonly = document.getElementById('chat-readonly');

    const listUrl = chat.dataset.listUrl;

    let loading = false;
    let sending = false;
    let requestVersion = 0;
    let lastSnapshot = null;

    const roles = {
        admin: 'Администратор',
        manager: 'Менеджер',
        technician: 'Специалист',
        user: 'Пользователь'
    };

    // Отображение ошибок
    function showError(message) {
        errorBox.textContent = message;
        errorBox.hidden = false;
    }

    function clearError() {
        errorBox.textContent = '';
        errorBox.hidden = true;
    }

    // Обработка ответа сервера
    async function parseResponse(response) {

        if (response.redirected) {
            throw new Error('Сессия истекла. Обновите страницу.');
        }

        const type = response.headers.get('Content-Type') || '';

        if (!type.includes('application/json')) {
            const error = new Error(
                `Ошибка сервера: ${response.status}`
            );

            error.status = response.status;

            throw error;
        }

        const data = await response.json();

        if (!response.ok) {
            const error = new Error(
                data.errors?.join('\n')
                || data.error
                || 'Не удалось выполнить запрос.'
            );

            error.status = response.status;

            throw error;
        }

        return data;
    }

    // Создание HTML-элемента сообщения
    function createMessage(comment) {

        const wrapper = document.createElement('div');

        wrapper.className = comment.isMine
            ? 'd-flex justify-content-end mb-3'
            : 'd-flex justify-content-start mb-3';

        const bubble = document.createElement('div');

        bubble.className =
            'isd-ticket-detail-description rounded-3 border p-3';

        bubble.style.maxWidth = '80%';
        bubble.style.minWidth = '140px';

        const author = document.createElement('div');
        author.className = 'fw-bold small mb-1';
        author.textContent = comment.author.name;

        const role = document.createElement('div');
        role.className = 'isd-tickets-description small mb-2';

        role.textContent =
            roles[comment.author.role] || comment.author.role;

        const text = document.createElement('div');

        text.style.whiteSpace = 'pre-wrap';
        text.style.overflowWrap = 'anywhere';

        text.textContent = comment.content;

        const date = document.createElement('div');

        date.className =
            'isd-tickets-description small text-end mt-2';

        date.textContent = new Date(
            comment.createdAt
        ).toLocaleString('ru-RU');

        bubble.append(author, role, text, date);
        wrapper.appendChild(bubble);

        return wrapper;
    }

    // Отображение истории переписки
    function renderMessages(comments) {

        const snapshot = JSON.stringify(comments);

        if (snapshot === lastSnapshot) {
            return;
        }

        const shouldScroll =
            lastSnapshot === null
            || messages.scrollHeight
            - messages.scrollTop
            - messages.clientHeight < 80;

        lastSnapshot = snapshot;

        messages.replaceChildren();

        if (comments.length === 0) {

            const empty = document.createElement('p');

            empty.className =
                'isd-tickets-description text-center mt-4';

            empty.textContent =
                'Сообщений пока нет. Начните обсуждение.';

            messages.appendChild(empty);

            return;
        }

        comments.forEach(comment => {
            messages.appendChild(createMessage(comment));
        });

        if (shouldScroll) {
            messages.scrollTop = messages.scrollHeight;
        }
    }

    // Обновление права отправки сообщений
    function updatePermission(canComment) {

        formContainer.hidden = !canComment;
        readonly.hidden = canComment;
    }

    // GET: получение сообщений
    async function loadMessages() {

        if (loading || sending) {
            return;
        }

        loading = true;

        const version = requestVersion;

        try {

            const response = await fetch(listUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json'
                },
                cache: 'no-store'
            });

            const data = await parseResponse(response);

            if (version !== requestVersion || sending) {
                return;
            }

            renderMessages(data.comments);
            updatePermission(data.canComment);

            connection.textContent = '● Подключено';

        } catch (error) {

            connection.textContent = 'Ошибка подключения';

            if (error.status === 401 || error.status === 403) {
                updatePermission(false);
                messages.replaceChildren();
                lastSnapshot = null;
                showError('Доступ к переписке запрещён.');
            }

            console.error(error);

        } finally {
            loading = false;
        }
    }

    // POST: отправка сообщения
    form.addEventListener('submit', async (event) => {

        event.preventDefault();

        if (sending) {
            return;
        }

        clearError();

        if (content.value.trim() === '') {

            showError('Введите текст сообщения.');

            return;
        }

        const formData = new FormData(form);

        sending = true;
        requestVersion++;

        submit.disabled = true;
        content.disabled = true;

        submit.textContent = 'Отправка...';

        try {

            const response = await fetch(form.action, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json'
                },
                body: formData
            });

            await parseResponse(response);

            form.reset();

            lastSnapshot = null;

        } catch (error) {

            showError(error.message);

        } finally {

            sending = false;

            submit.disabled = false;
            content.disabled = false;

            submit.textContent = 'Отправить сообщение →';
        }

        await loadMessages();

        content.focus();
    });

    // Первоначальная загрузка
    loadMessages();

    // Автоматическое обновление каждые 2 секунды
    setInterval(loadMessages, 2000);

});