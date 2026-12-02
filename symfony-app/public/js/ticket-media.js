document.addEventListener('DOMContentLoaded', () => {

    const input = document.querySelector('[data-media-file]');
    const preview = document.querySelector('[data-media-preview]');
    const image = document.querySelector('[data-media-preview-image]');
    const info = document.querySelector('[data-media-preview-info]');

    let previewUrl = null;

    const allowedTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    function clearPreview() {
        // Освобождаем ранее созданный URL
        if (previewUrl !== null) {
            URL.revokeObjectURL(previewUrl);
            previewUrl = null;
        }

        image.removeAttribute('src');
        info.textContent = '';
        preview.hidden = true;
    }

    if (input && preview && image && info) {

        input.addEventListener('change', () => {

            clearPreview();

            const file = input.files[0];

            if (!file) {
                return;
            }

            // Клиентская проверка для удобства пользователя
            if (!allowedTypes.includes(file.type)) {
                alert('Выберите JPEG, PNG или WebP.');
                input.value = '';
                return;
            }

            if (file.size > 5_000_000) {
                alert('Размер изображения не должен превышать 5 МБ.');
                input.value = '';
                return;
            }

            // Создаём временный URL локального изображения
            previewUrl = URL.createObjectURL(file);

            image.src = previewUrl;

            info.textContent =
                file.name + ' · ' +
                (file.size / 1024).toFixed(1) + ' КБ';

            preview.hidden = false;
        });
    }

    // Подтверждение удаления изображения
    document.querySelectorAll('[data-media-delete]')
        .forEach(form => {

            form.addEventListener('submit', event => {

                if (!confirm('Вы действительно хотите удалить изображение?')) {
                    event.preventDefault();
                }

            });

        });

});