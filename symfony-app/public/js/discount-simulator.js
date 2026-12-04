(() => {
    function initSimulator() {
        const form = document.getElementById(
            'discount-simulator-form'
        );

        if (!form || form.isdSimulatorInitialized) {
            return;
        }

        form.isdSimulatorInitialized = true;

        const quantityInput = form.querySelector(
            '[name$="[quantity]"]'
        );

        const priceInput = form.querySelector(
            '[name$="[price]"]'
        );

        const costInput = form.querySelector(
            '[name$="[cost]"]'
        );

        const discountInput = form.querySelector(
            '[name$="[discountPercent]"]'
        );

        if (
            !quantityInput ||
            !priceInput ||
            !costInput ||
            !discountInput
        ) {
            return;
        }

        const results = document.getElementById(
            'simulator-results'
        );

        const error = document.getElementById(
            'simulator-error'
        );

        const growth = document.getElementById(
            'simulator-growth'
        );

        const impossible = document.getElementById(
            'simulator-impossible'
        );

        const integerFormat = new Intl.NumberFormat('ru-RU');

        // Преобразуем рубли в копейки без ошибок float
        function parseMoney(value) {
            const match = value.trim().match(
                /^([0-9]{1,8})(?:[.,]([0-9]{1,2}))?$/
            );

            if (!match) {
                return null;
            }

            const rubles = BigInt(match[1]);

            const kopecks = BigInt(
                (match[2] || '').padEnd(2, '0')
            );

            const amount = rubles * 100n + kopecks;

            return amount <= 2147483647n
                ? amount
                : null;
        }

        function parseInteger(value, min, max) {
            value = value.trim();

            if (!/^[0-9]{1,6}$/.test(value)) {
                return null;
            }

            const number = BigInt(value);

            return number >= min && number <= max
                ? number
                : null;
        }

        // Форматирование целых копеек и сотых долей процента
        function formatDecimal(value) {
            const negative = value < 0n;
            const absolute = negative ? -value : value;

            const whole = integerFormat.format(
                absolute / 100n
            );

            const fraction = String(
                absolute % 100n
            ).padStart(2, '0');

            return `${negative ? '-' : ''}${whole},${fraction}`;
        }

        function formatMoney(value) {
            return formatDecimal(value) + ' ₽';
        }

        function roundRatio(numerator, denominator) {
            const negative = numerator < 0n;

            const absolute = negative
                ? -numerator
                : numerator;

            const rounded = (
                absolute * 2n + denominator
            ) / (denominator * 2n);

            return negative ? -rounded : rounded;
        }

        // Повторяем правила серверного ProfitabilityService
        function calculate(quantity, price, cost, percent) {
            const subtotal = quantity * price;

            const discount = (
                subtotal * percent + 50n
            ) / 100n;

            const revenue = subtotal - discount;
            const totalCost = quantity * cost;
            const grossProfit = revenue - totalCost;

            const grossMargin = revenue > 0n
                ? roundRatio(
                    grossProfit * 10000n,
                    revenue
                )
                : null;

            return {
                subtotal,
                discount,
                revenue,
                cost: totalCost,
                grossProfit,
                grossMargin
            };
        }

        function setText(id, value) {
            const element = document.getElementById(id);

            if (element) {
                element.textContent = value;
            }
        }

        function renderScenario(prefix, scenario) {
            const moneyFields = [
                'subtotal',
                'discount',
                'revenue',
                'cost',
                'grossProfit'
            ];

            moneyFields.forEach(field => {
                setText(
                    `${prefix}-${field}`,
                    formatMoney(scenario[field])
                );
            });

            setText(
                `${prefix}-grossMargin`,
                scenario.grossMargin === null
                    ? '—'
                    : formatDecimal(scenario.grossMargin) + '%'
            );

            const profitElement = document.getElementById(
                `${prefix}-grossProfit`
            );

            profitElement.classList.toggle(
                'text-danger',
                scenario.grossProfit < 0n
            );

            profitElement.classList.toggle(
                'text-success',
                scenario.grossProfit > 0n
            );
        }

        function updateSimulator() {
            const quantity = parseInteger(
                quantityInput.value,
                1n,
                100000n
            );

            const price = parseMoney(priceInput.value);
            const cost = parseMoney(costInput.value);

            const discount = parseInteger(
                discountInput.value,
                0n,
                100n
            );

            const valid =
                quantity !== null &&
                price !== null &&
                cost !== null &&
                discount !== null;

            error.hidden = valid;
            results.hidden = !valid;

            if (!valid) {
                return;
            }

            // Сценарий без скидки
            const withoutDiscount = calculate(
                quantity,
                price,
                cost,
                0n
            );

            // Сценарий с указанной скидкой
            const withDiscount = calculate(
                quantity,
                price,
                cost,
                discount
            );

            renderScenario(
                'withoutDiscount',
                withoutDiscount
            );

            renderScenario(
                'withDiscount',
                withDiscount
            );

            const difference =
                withDiscount.grossProfit -
                withoutDiscount.grossProfit;

            const differenceElement = document.getElementById(
                'simulator-profit-difference'
            );

            differenceElement.textContent =
                formatMoney(difference);

            differenceElement.classList.toggle(
                'text-danger',
                difference < 0n
            );

            differenceElement.classList.toggle(
                'text-success',
                difference >= 0n
            );

            // Минимальный объём продаж для сохранения прибыли
            const unitProfitScaled =
                price * (100n - discount) - cost * 100n;

            let requiredQuantity = null;

            if (difference >= 0n) {
                requiredQuantity = quantity;
            } else if (unitProfitScaled > 0n) {
                const numerator =
                    withoutDiscount.grossProfit * 100n - 49n;

                requiredQuantity = (
                    numerator + unitProfitScaled - 1n
                ) / unitProfitScaled;

                if (requiredQuantity < quantity) {
                    requiredQuantity = quantity;
                }
            }

            growth.hidden = requiredQuantity === null;
            impossible.hidden = requiredQuantity !== null;

            if (requiredQuantity !== null) {
                const growthPercent = roundRatio(
                    (requiredQuantity - quantity) * 10000n,
                    quantity
                );

                setText(
                    'simulator-required-quantity',
                    integerFormat.format(requiredQuantity)
                );

                setText(
                    'simulator-growth-percent',
                    '+' + formatDecimal(growthPercent) + '%'
                );
            }
        }

        // Отслеживаем изменение всех четырёх параметров
        form.addEventListener('input', updateSimulator);
        form.addEventListener('change', updateSimulator);

        updateSimulator();
    }

    // Поддержка обычной навигации и Symfony UX Turbo
    document.addEventListener(
        'DOMContentLoaded',
        initSimulator
    );

    document.addEventListener(
        'turbo:load',
        initSimulator
    );

    initSimulator();
})();