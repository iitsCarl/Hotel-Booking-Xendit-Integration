(function () {
    'use strict';

    const elements = Array.from(document.querySelectorAll('.js-relative-time[data-timestamp]'));
    if (!elements.length || typeof Intl === 'undefined' || !Intl.RelativeTimeFormat) {
        return;
    }

    const formatter = new Intl.RelativeTimeFormat(
        document.documentElement.lang || undefined,
        { numeric: 'auto' }
    );
    const units = [
        ['year', 31536000],
        ['month', 2592000],
        ['day', 86400],
        ['hour', 3600],
        ['minute', 60],
        ['second', 1]
    ];

    const update = function () {
        const now = Math.floor(Date.now() / 1000);
        elements.forEach(function (element) {
            const timestamp = Number.parseInt(element.dataset.timestamp || '', 10);
            if (!Number.isFinite(timestamp) || timestamp <= 0) {
                return;
            }

            const difference = timestamp - now;
            const absoluteDifference = Math.abs(difference);
            let selectedUnit = units[units.length - 1];
            for (let index = 0; index < units.length; index += 1) {
                if (absoluteDifference >= units[index][1]) {
                    selectedUnit = units[index];
                    break;
                }
            }

            const unitDifference = difference / selectedUnit[1];
            const roundedDifference = unitDifference < 0
                ? -Math.round(Math.abs(unitDifference))
                : Math.round(unitDifference);
            element.textContent = formatter.format(roundedDifference, selectedUnit[0]);
        });
    };

    update();
    window.setInterval(update, 60000);
}());
