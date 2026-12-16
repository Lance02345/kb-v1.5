<script>
    // Stops a form being sent twice. The server also refuses copies (PreventDuplicateSubmissions).
    (function () {
        function setLocked(form, locked) {
            form.dataset.submitting = locked ? '1' : '';
            var buttons = Array.prototype.filter.call(form.elements, function (el) {
                return el.type === 'submit' || el.type === 'image';
            });
            buttons.forEach(function (button) {
                if (locked && !button.disabled) {
                    button.dataset.lockedHere = '1';
                    button.dataset.label = button.tagName === 'INPUT' ? button.value : button.innerHTML;
                    button.disabled = true;
                    button.style.opacity = '0.6';
                    if (button.textContent.trim() || button.tagName === 'INPUT') {
                        button[button.tagName === 'INPUT' ? 'value' : 'textContent'] = 'Please wait...';
                    }
                } else if (!locked && button.dataset.lockedHere) {
                    button.disabled = false;
                    button.style.opacity = '';
                    button[button.tagName === 'INPUT' ? 'value' : 'innerHTML'] = button.dataset.label;
                    delete button.dataset.lockedHere;
                }
            });
        }

        // On window, so it runs after the page's own checks, which may cancel the submit.
        window.addEventListener('submit', function (event) {
            var form = event.target;
            if (event.defaultPrevented || (form.getAttribute('method') || '').toLowerCase() !== 'post') return;
            if (form.dataset.submitting === '1') {
                event.preventDefault();
                return;
            }
            form.dataset.submitting = '1';
            // After the browser has read the form, so the clicked button's value is still sent.
            setTimeout(function () { setLocked(form, true); }, 0);
            // In case the connection dropped. The server still ignores copies.
            setTimeout(function () { setLocked(form, false); }, 120000);
        });

        // Coming back with the back button shows the page as it was left.
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) document.querySelectorAll('form[data-submitting="1"]').forEach(function (form) { setLocked(form, false); });
        });
    })();
</script>
