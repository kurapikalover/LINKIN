
document.addEventListener('DOMContentLoaded', function () {

    /* =========================================
       REQUEST SEARCH AND FILTER
    ========================================= */

    const requestSearch = document.getElementById('requestSearch');
    const requestTypeFilter = document.getElementById('requestTypeFilter');
    const requestItems = document.querySelectorAll('.request-content');
    const requestNoMatch = document.getElementById('requestNoMatch');

    function filterRequests() {
        const searchValue = requestSearch?.value.trim().toLowerCase() || '';
        const selectedType = requestTypeFilter?.value || 'all';

        let visibleCount = 0;

        requestItems.forEach(function (item) {
            const text = item.textContent.toLowerCase();
            const type = item.dataset.type || '';

            const matchesSearch = text.includes(searchValue);
            const matchesType =
                selectedType === 'all' || type === selectedType;

            const visible = matchesSearch && matchesType;

            item.hidden = !visible;

            if (visible) {
                visibleCount++;
            }
        });

        if (requestNoMatch) {
            requestNoMatch.hidden = visibleCount !== 0;
        }
    }

    requestSearch?.addEventListener('input', filterRequests);
    requestTypeFilter?.addEventListener('change', filterRequests);


    /* =========================================
       REQUEST FILTER PANEL
    ========================================= */

    const requestFilterBtn = document.getElementById('requestFilterBtn');
    const requestFilterPanel = document.getElementById('requestFilterPanel');
    const requestFilterReset = document.getElementById('requestFilterReset');

    if (requestFilterBtn && requestFilterPanel) {

        requestFilterBtn.addEventListener('click', function () {
            requestFilterPanel.hidden = !requestFilterPanel.hidden;

            requestFilterBtn.setAttribute(
                'aria-expanded',
                String(!requestFilterPanel.hidden)
            );
        });
    }

    requestFilterReset?.addEventListener('click', function () {
        if (requestSearch) requestSearch.value = '';
        if (requestTypeFilter) requestTypeFilter.value = 'all';

        filterRequests();
    });


    /* =========================================
       FEEDBACK SEARCH AND FILTER
    ========================================= */

    const feedbackSearch = document.getElementById('feedbackSearch');
    const feedbackItems = document.querySelectorAll('.feedback-content');
    const feedbackNoMatch = document.getElementById('feedbackNoMatch');

    function filterFeedback() {
        const searchValue = feedbackSearch?.value.trim().toLowerCase() || '';

        let visibleCount = 0;

        feedbackItems.forEach(function (item) {
            const matches = item.textContent.toLowerCase().includes(searchValue);

            item.hidden = !matches;

            if (matches) {
                visibleCount++;
            }
        });

        if (feedbackNoMatch) {
            feedbackNoMatch.hidden = visibleCount !== 0;
        }
    }

    feedbackSearch?.addEventListener('input', filterFeedback);


    /* =========================================
       POPUP ELEMENTS
    ========================================= */

    const modals = document.querySelectorAll('.modal');

    const openButtons = document.querySelectorAll('[data-open]');

    const closeButtons = document.querySelectorAll('[data-close]');


    /* =========================================
       OPEN POPUP
    ========================================= */

    function openModal(modal) {
        if (!modal) return;

        if (typeof modal.showModal === 'function') {
            if (!modal.open) {
                modal.showModal();
            }
        } else {
            modal.hidden = false;
        }

        document.body.classList.add('modal-open');
    }

    openButtons.forEach(function (button) {

        button.addEventListener('click', function () {
            const modalId = button.dataset.open;
            const modal = document.getElementById(modalId);

            openModal(modal);
        });
    });


    /* =========================================
       CLOSE POPUP
    ========================================= */

    function closeModal(modal) {
        if (!modal) return;

        if (typeof modal.close === 'function' && modal.open) {
            modal.close();
        } else {
            modal.hidden = true;
        }

        const anotherOpen = Array.from(modals).some(function (item) {
            return item.open || !item.hidden;
        });

        if (!anotherOpen) {
            document.body.classList.remove('modal-open');
        }
    }

    closeButtons.forEach(function (button) {

        button.addEventListener('click', function () {
            closeModal(button.closest('.modal'));
        });
    });


    /* =========================================
       CLOSE WHEN CLICKING OUTSIDE
    ========================================= */

    modals.forEach(function (modal) {

        modal.addEventListener('click', function (event) {

            if (event.target === modal) {
                closeModal(modal);
            }
        });

    });


    /* =========================================
       CLOSE WITH ESCAPE
    ========================================= */

    document.addEventListener('keydown', function (event) {

        if (event.key !== 'Escape') return;

        modals.forEach(function (modal) {

            if (modal.open) {
                modal.close();
            } else if (!modal.hidden) {
                modal.hidden = true;
            }

        });

        document.body.classList.remove('modal-open');
    });


    /* =========================================
       CHANGE REQUEST DETAILS POPUP
    ========================================= */

    document.querySelectorAll('[data-open]').forEach(function (button) {

        const modalId = button.dataset.open;

        if (!modalId || !modalId.startsWith('req-')) return;

        button.addEventListener('click', function () {
            openModal(document.getElementById(modalId));
        });

    });


    /* =========================================
       CONFIRMATION POPUP
    ========================================= */

    const confirmDialog = document.getElementById('confirmDialog');
    const confirmText = document.getElementById('confirmText');
    const confirmYes = document.getElementById('confirmYes');
    const confirmNo = document.getElementById('confirmNo');

    let pendingForm = null;

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {

        form.addEventListener('submit', function (event) {

            event.preventDefault();

            if (!confirmDialog || !confirmText || !confirmYes) {
                form.submit();
                return;
            }

            pendingForm = form;

            confirmText.textContent = form.dataset.confirm;

            openModal(confirmDialog);
        });

    });

    confirmYes?.addEventListener('click', function () {

        if (!pendingForm) return;

        const form = pendingForm;
        pendingForm = null;

        closeModal(confirmDialog);

        form.submit();
    });

    confirmNo?.addEventListener('click', function () {
        pendingForm = null;
        closeModal(confirmDialog);
    });


    /* =========================================
       EXPERIENCE REQUIREMENT - ADD CLUB
    ========================================= */

    const expRequirement = document.getElementById('exp_requirement');
    const experienceLevelGroup = document.getElementById('experience-level-group');
    const experienceLevel = document.getElementById('exp_level');

    if (expRequirement && experienceLevelGroup) {

        function updateExperienceLevel() {

            const required = expRequirement.value === 'true';

            experienceLevelGroup.hidden = !required;

            if (experienceLevel) {
                experienceLevel.required = required;

                if (!required) {
                    experienceLevel.value = '';
                }
            }
        }

        expRequirement.addEventListener('change', updateExperienceLevel);

        updateExperienceLevel();
    }


    /* =========================================
       ADD CLUB / EVENT / ACHIEVEMENT POPUPS
    ========================================= */

    // Reset forms when their popup is closed.

    ['clubDialog', 'eventDialog', 'achievementDialog'].forEach(function (id) {

        const modal = document.getElementById(id);

        if (!modal) return;

        modal.addEventListener('close', function () {
            const form = modal.querySelector('form');

            if (form) {
                form.reset();
            }

            // Restore the experience requirement field state.
            if (expRequirement && experienceLevelGroup) {
                expRequirement.dispatchEvent(new Event('change'));
            }
        });

    });


    /* =========================================
       FEEDBACK FILTER BUTTON
    ========================================= */

    const feedbackFilterBtn = document.getElementById('feedbackFilterBtn');

    feedbackFilterBtn?.addEventListener('click', function () {
        if (feedbackSearch) {
            feedbackSearch.focus();
        }
    });

});
