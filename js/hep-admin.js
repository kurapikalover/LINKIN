
document.addEventListener('DOMContentLoaded', function () {

    // =========================================
    // PENDING REQUEST SEARCH AND FILTER
    // =========================================

    const searchInput = document.getElementById('requestSearch');
    const typeSelect = document.getElementById('requestTypeFilter');
    const filterBtn = document.getElementById('requestFilterBtn');
    const panel = document.getElementById('requestFilterPanel');
    const resetBtn = document.getElementById('requestFilterReset');
    const noMatch = document.getElementById('requestNoMatch');

    const cards = document.querySelectorAll(
        '.pending-request .request-content'
    );

    function applyFilter() {

        if (!searchInput || !typeSelect || !noMatch) {
            return;
        }

        const query = searchInput.value.trim().toLowerCase();
        const type = typeSelect.value;

        let shown = 0;

        cards.forEach(card => {

            const typeOk =
                type === 'all' || card.dataset.type === type;

            const text = [
                card.querySelector('h3'),
                card.querySelector('h5')
            ]
                .map(el => el ? el.textContent : '')
                .join(' ')
                .toLowerCase();

            const textOk =
                query === '' || text.includes(query);

            card.hidden = !(typeOk && textOk);

            if (!card.hidden) {
                shown++;
            }
        });

        noMatch.hidden = !(cards.length > 0 && shown === 0);
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilter);
    }

    if (typeSelect) {
        typeSelect.addEventListener('change', applyFilter);
    }

    if (filterBtn && panel) {

        filterBtn.addEventListener('click', function () {

            panel.hidden = !panel.hidden;

            filterBtn.setAttribute(
                'aria-expanded',
                String(!panel.hidden)
            );
        });
    }

    if (resetBtn && searchInput && typeSelect) {

        resetBtn.addEventListener('click', function () {

            searchInput.value = '';
            typeSelect.value = 'all';

            applyFilter();
        });
    }


    // =========================================
    // OPEN REQUEST DETAILS POPUPS
    // =========================================

    document.querySelectorAll('[data-open]').forEach(button => {

        button.addEventListener('click', function () {

            const dialogId = this.dataset.open;
            const dialog = document.getElementById(dialogId);

            if (dialog && dialog.tagName === 'DIALOG') {
                dialog.showModal();
            }

        });

    });


    // =========================================
    // CLOSE POPUPS
    // =========================================

    document.querySelectorAll('[data-close]').forEach(button => {

        button.addEventListener('click', function () {

            const dialog = this.closest('dialog');

            if (dialog) {
                dialog.close();
            }

        });

    });


    // =========================================
    // CLOSE POPUP WHEN CLICKING OUTSIDE
    // =========================================

    document.querySelectorAll('dialog.modal').forEach(dialog => {

        dialog.addEventListener('click', function (event) {

            if (event.target === dialog) {
                dialog.close();
            }

        });

    });


    // =========================================
    // CONFIRMATION POPUP
    // =========================================

    const confirmDialog = document.getElementById('confirmDialog');
    const confirmText = document.getElementById('confirmText');
    const confirmNo = document.getElementById('confirmNo');
    const confirmYes = document.getElementById('confirmYes');

    let pendingForm = null;

    document.querySelectorAll('form[data-confirm]').forEach(form => {

        form.addEventListener('submit', function (event) {

            event.preventDefault();

            pendingForm = this;

            if (!confirmDialog || !confirmText || !confirmYes) {
                pendingForm = null;
                this.submit();
                return;
            }

            confirmText.textContent = this.dataset.confirm;

            confirmDialog.showModal();

        });

    });

    document.querySelectorAll('button[data-confirm]').forEach(button => {

        button.addEventListener('click', function (event) {

            event.preventDefault();

            const form = this.closest('form');

            if (!form) {
                return;
            }

            pendingForm = form;

            if (!confirmDialog || !confirmText || !confirmYes) {
                pendingForm = null;

                // Preserve the clicked submit button's decision.
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = this.name;
                hidden.value = this.value;
                form.appendChild(hidden);

                form.requestSubmit();
                return;
            }

            confirmText.textContent = this.dataset.confirm;

            // Remember which decision button was clicked.
            confirmYes.dataset.submitName = this.name;
            confirmYes.dataset.submitValue = this.value;

            confirmDialog.showModal();

        });

    });


    if (confirmNo && confirmDialog) {

        confirmNo.addEventListener('click', function () {

            confirmDialog.close();
            pendingForm = null;

        });

    }


    if (confirmYes && confirmDialog) {

        confirmYes.addEventListener('click', function () {

            if (!pendingForm) {
                confirmDialog.close();
                return;
            }

            const form = pendingForm;

            const submitName = this.dataset.submitName;
            const submitValue = this.dataset.submitValue;

            pendingForm = null;

            if (submitName) {

                const hidden = document.createElement('input');

                hidden.type = 'hidden';
                hidden.name = submitName;
                hidden.value = submitValue;

                form.appendChild(hidden);
            }

            confirmDialog.close();

            form.submit();

        });

    }

});
