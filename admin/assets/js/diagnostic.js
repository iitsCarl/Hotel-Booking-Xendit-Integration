// Diagnostic screen: copy of the report and of the command, wait of the manual run.
(function () {
    'use strict';

    var copyText = function (text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise(function (resolve, reject) {
            var area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            try {
                document.execCommand('copy') ? resolve() : reject(new Error('copy'));
            } catch (error) {
                reject(error);
            } finally {
                document.body.removeChild(area);
            }
        });
    };

    document.querySelectorAll('.js-diag-copy').forEach(function (button) {
        var label = button.innerHTML;
        button.addEventListener('click', function () {
            var target = document.getElementById(button.getAttribute('data-copy-target') || '');
            if (!target) {
                return;
            }
            var text = 'value' in target ? target.value : target.textContent;
            copyText(text).then(function () {
                button.textContent = button.getAttribute('data-copied') || '';
                window.setTimeout(function () {
                    button.innerHTML = label;
                }, 2000);
            }, function () {
                // The browser refused: the report is selected for a manual copy.
                var details = target.closest('details');
                if (details) {
                    details.open = true;
                }
                if (typeof target.select === 'function') {
                    target.focus();
                    target.select();
                }
            });
        });
    });

    document.querySelectorAll('.js-diag-run').forEach(function (button) {
        button.form.addEventListener('submit', function () {
            button.disabled = true;
            button.textContent = button.getAttribute('data-running') || '';
        });
    });
})();
