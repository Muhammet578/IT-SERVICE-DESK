document.addEventListener('DOMContentLoaded', () => {
    const discountInput = document.getElementById(
        'commercial_settings_discountPercent'
    );

    const totals = document.getElementById('commercial-totals');

    if (!discountInput || !totals) {
        return;
    }

    // Исходные суммы в копейках
    const subtotal = BigInt(totals.dataset.subtotal);
    const cost = BigInt(totals.dataset.cost);

    const moneyFormat = new Intl.NumberFormat('ru-RU', {
        style: 'currency',
        currency: 'RUB'
    });

    function updateTotals() {
        const percent = Number(discountInput.value);

        if (
            discountInput.value === '' ||
            !Number.isInteger(percent) ||
            percent < 0 ||
            percent > 100
        ) {
            return;
        }

        // Пересчитываем скидку и финансовые показатели
        const discount = (subtotal * BigInt(percent) + 50n) / 100n;
        const revenue = subtotal - discount;
        const profit = revenue - cost;

        const margin = revenue > 0n
            ? (Number(profit) / Number(revenue) * 100).toFixed(2) + '%'
            : '—';

        document.getElementById('total-discount').textContent =
            moneyFormat.format(Number(discount) / 100);

        document.getElementById('total-revenue').textContent =
            moneyFormat.format(Number(revenue) / 100);

        document.getElementById('total-profit').textContent =
            moneyFormat.format(Number(profit) / 100);

        document.getElementById('total-margin').textContent =
            margin;
    }

    // Перерасчёт при каждом изменении скидки
    discountInput.addEventListener('input', updateTotals);

    updateTotals();
});