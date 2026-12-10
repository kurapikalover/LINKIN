


document.addEventListener('DOMContentLoaded', function () {

    // ========================================
    // APPLICATION SEARCH
    // ========================================

    const applicationSearch = document.getElementById('applicationSearch');
    const applicationTypeFilter = document.getElementById('applicationTypeFilter');
    const applicationCards = document.querySelectorAll('.application-card');
    const applicationNoResults = document.getElementById('applicationNoResults');

    function filterApplications() {

        const searchTerm = applicationSearch
            ? applicationSearch.value.toLowerCase().trim()
            : '';

        const selectedType = applicationTypeFilter
            ? applicationTypeFilter.value
            : 'all';

        let visibleCount = 0;

        applicationCards.forEach(function (card) {

            const name = card.dataset.name || '';
            const userId = card.dataset.userId || '';
            const type = card.dataset.type || '';

            const matchesSearch =
                name.includes(searchTerm) ||
                userId.includes(searchTerm);

            const matchesType =
                selectedType === 'all' ||
                selectedType === type;

            const visible = matchesSearch && matchesType;

            card.style.display = visible ? '' : 'none';

            if (visible) {
                visibleCount++;
            }

        });

        if (applicationNoResults) {
            applicationNoResults.hidden = visibleCount !== 0;
        }
    }

    if (applicationSearch) {
        applicationSearch.addEventListener('input', filterApplications);
    }

    if (applicationTypeFilter) {
        applicationTypeFilter.addEventListener('change', filterApplications);
    }


    // ========================================
    // APPLICATION FILTER PANEL
    // ========================================

    const applicationFilterToggle = document.getElementById('applicationFilterToggle');
    const applicationFilterPanel = document.getElementById('applicationFilterPanel');

    if (applicationFilterToggle && applicationFilterPanel) {

        applicationFilterToggle.addEventListener('click', function () {

            const isExpanded =
                applicationFilterToggle.getAttribute('aria-expanded') === 'true';

            applicationFilterToggle.setAttribute(
                'aria-expanded',
                String(!isExpanded)
            );

            applicationFilterPanel.hidden = isExpanded;

        });

    }


    // ========================================
    // INTERVIEW SEARCH
    // ========================================

    const interviewSearch = document.getElementById('interviewSearch');
    const interviewCards = document.querySelectorAll('.interview-section');
    const interviewNoResults = document.getElementById('interviewNoResults');

    if (interviewSearch) {

        interviewSearch.addEventListener('input', function () {

            const searchTerm = interviewSearch.value.toLowerCase().trim();

            let visibleCount = 0;

            interviewCards.forEach(function (card) {

                const name = card.dataset.name || '';
                const userId = card.dataset.userId || '';

                const visible =
                    name.includes(searchTerm) ||
                    userId.includes(searchTerm);

                card.style.display = visible ? '' : 'none';

                if (visible) {
                    visibleCount++;
                }

            });

            if (interviewNoResults) {
                interviewNoResults.hidden = visibleCount !== 0;
            }

        });

    }


    // ========================================
    // EXPAND INTERVIEW DETAILS
    // ========================================

    document.querySelectorAll('.expand-details-btn').forEach(function (button) {

        button.addEventListener('click', function () {

            const card = button.closest('.interview-section');

            if (!card) {
                return;
            }

            const extra = card.querySelector('.interview-extra');

            if (!extra) {
                return;
            }

            const expanded =
                button.getAttribute('aria-expanded') === 'true';

            button.setAttribute(
                'aria-expanded',
                String(!expanded)
            );

            extra.hidden = expanded;

            button.textContent = expanded
                ? 'Expand Details'
                : 'Hide Details';

        });

    });

});

