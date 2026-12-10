
document.addEventListener('DOMContentLoaded', () => {

    // =========================
    // MEMBER SEARCH AND FILTERS
    // =========================

    const searchInput = document.getElementById('memberSearch');
    const positionFilter = document.getElementById('positionFilter');
    const adminFilter = document.getElementById('adminFilter');

    const memberRows = document.querySelectorAll('.member-row');
    const allMemberRows = document.querySelectorAll('.all-member-row');

    const memberRowsContainer = document.getElementById('memberRows');
    const allMemberRowsContainer = document.getElementById('allMemberRows');


    function filterMemberRows(rows, container, emptyRowId, columnCount) {

        if (!rows.length) return;

        const searchValue = searchInput
            ? searchInput.value.toLowerCase().trim()
            : '';

        const selectedPosition = positionFilter
            ? positionFilter.value
            : 'all';

        const selectedAdmin = adminFilter
            ? adminFilter.value
            : 'all';

        let visibleCount = 0;

        rows.forEach(row => {

            const name = (row.dataset.name || '').toLowerCase();
            const userId = (row.dataset.userId || '').toLowerCase();

            const position = row.dataset.position || '';
            const admin = row.dataset.admin || '';

            const matchesSearch =
                name.includes(searchValue) ||
                userId.includes(searchValue);

            const matchesPosition =
                selectedPosition === 'all' ||
                position === selectedPosition;

            const matchesAdmin =
                selectedAdmin === 'all' ||
                admin === selectedAdmin;

            const shouldShow =
                matchesSearch &&
                matchesPosition &&
                matchesAdmin;

            row.style.display = shouldShow ? '' : 'none';

            if (shouldShow) {
                visibleCount++;
            }

        });


        // Display a message when no members match.

        let emptyRow = document.getElementById(emptyRowId);

        if (visibleCount === 0) {

            if (!emptyRow && container) {

                emptyRow = document.createElement('tr');
                emptyRow.id = emptyRowId;

                const cell = document.createElement('td');

                cell.colSpan = columnCount;
                cell.textContent = 'No matching members found.';

                emptyRow.appendChild(cell);
                container.appendChild(emptyRow);

            }

            if (emptyRow) {
                emptyRow.style.display = '';
            }

        } else if (emptyRow) {

            emptyRow.style.display = 'none';

        }

    }


    function filterMembers() {

        filterMemberRows(
            memberRows,
            memberRowsContainer,
            'noMatchingMembers',
            3
        );

        filterMemberRows(
            allMemberRows,
            allMemberRowsContainer,
            'noMatchingAllMembers',
            5
        );

    }


    if (searchInput) {
        searchInput.addEventListener('input', filterMembers);
    }

    if (positionFilter) {
        positionFilter.addEventListener('change', filterMembers);
    }

    if (adminFilter) {
        adminFilter.addEventListener('change', filterMembers);
    }


    // =========================
    // VIEW ALL MEMBERS
    // =========================

    const viewAllMembersButton =
        document.getElementById('viewAllMembersButton');

    const allMembersSection =
        document.getElementById('allMembersSection');


    if (viewAllMembersButton && allMembersSection) {

        viewAllMembersButton.addEventListener('click', function () {

            const isExpanded =
                this.getAttribute('aria-expanded') === 'true';

            const shouldExpand = !isExpanded;

            allMembersSection.hidden = !shouldExpand;

            this.setAttribute(
                'aria-expanded',
                String(shouldExpand)
            );

            this.textContent = shouldExpand
                ? 'Hide All Members'
                : 'View All Members';

            if (shouldExpand) {

                allMembersSection.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });

            }

        });

    }


    // =========================
    // MEMBER DETAILS MODAL
    // =========================

    const memberModal = document.getElementById('memberModal');
    const closeMemberModal = document.getElementById('closeMemberModal');

    const detailName = document.getElementById('detailName');
    const detailUserId = document.getElementById('detailUserId');
    const detailEmail = document.getElementById('detailEmail');
    const detailFaculty = document.getElementById('detailFaculty');
    const detailPosition = document.getElementById('detailPosition');
    const detailAdmin = document.getElementById('detailAdmin');

    const detailMemberUserId = document.getElementById('detailMemberUserId');
    const detailMobile = document.getElementById('detailMobile');

    const editMemberButton = document.getElementById('editMemberButton');
    const saveMemberButton = document.getElementById('saveMemberButton');
    const cancelMemberEdit = document.getElementById('cancelMemberEdit');

    const memberMobileForm = document.getElementById('memberMobileForm');

    let originalMobileNumber = '';


    // =========================
    // PRESIDENT MEMBER CONTROLS
    // =========================

    const presidentMemberControls =
        document.getElementById('presidentMemberControls');

    const presidentMemberUserIds =
        document.querySelectorAll('.presidentMemberUserId');

    const memberPositionSelect =
        document.getElementById('memberPositionSelect');

    const memberAdminSelect =
        document.getElementById('memberAdminSelect');

    const memberPositionForm =
        document.getElementById('memberPositionForm');

    const memberAdminForm =
        document.getElementById('memberAdminForm');

    const removeMemberForm =
        document.getElementById('removeMemberForm');


    // Get the logged-in user's ID from the modal.

    const currentUserId = memberModal
        ? (memberModal.dataset.currentUserId || '').trim()
        : '';


    // Populate the President-only forms for the selected member.

    function updatePresidentMemberControls(row) {

        if (!presidentMemberControls || !row) return;

        const selectedUserId =
            (row.dataset.userIdDisplay || '').trim();

        const positionName =
            (row.dataset.positionDisplay || '').trim().toLowerCase();

        const positionId =
            (row.dataset.positionId || '').trim();

        const isAdmin =
            row.dataset.admin === 'admin';

        // The President must not manage themselves.

        const isSelf =
            selectedUserId === currentUserId;

        // No President should be modified or removed.

        const isPresident =
            positionName === 'president';

        const canManageMember =
            !isSelf && !isPresident;

        // Hide all President controls for self or another President.

        presidentMemberControls.hidden = !canManageMember;

        if (!canManageMember) {
            return;
        }

        // Populate the target member's ID in every form.

        presidentMemberUserIds.forEach(input => {
            input.value = selectedUserId;
        });

        // Select the member's current position.
        // A position ID of 0 or an empty value means Regular Member.

        if (memberPositionSelect) {

            const selectedPositionId =
                positionId === '0' ? '' : positionId;

            memberPositionSelect.value = selectedPositionId;

            // If the position is unavailable, default to Regular Member.

            if (memberPositionSelect.value !== selectedPositionId) {
                memberPositionSelect.value = '';
            }

        }

    }


    // Confirm removal of a member.

    if (removeMemberForm) {

        removeMemberForm.addEventListener('submit', function (e) {

            const confirmed = window.confirm(
                'Are you sure you want to remove this member from the club?\n\n' +
                'Their membership status will be changed to Disenrolled. ' +
                'Their university account and membership record will remain in the system.'
            );

            if (!confirmed) {
                e.preventDefault();
            }

        });

    }


    // =========================
    // MEMBER MOBILE EDIT MODE
    // =========================

    function setMemberEditMode(editing) {

        if (
            !detailMobile ||
            !editMemberButton ||
            !saveMemberButton ||
            !cancelMemberEdit
        ) {
            return;
        }

        detailMobile.disabled = !editing;

        editMemberButton.hidden = editing;
        saveMemberButton.hidden = !editing;
        cancelMemberEdit.hidden = !editing;

        if (editing) {
            detailMobile.focus();
        }

    }


    // =========================
    // OPEN MEMBER DETAILS MODAL
    // =========================

    function openMemberModal(row) {

        if (!memberModal || !row) return;

        const isAdmin = row.dataset.admin === 'admin';

        if (detailName) {
            detailName.textContent = row.dataset.nameDisplay || '-';
        }

        if (detailUserId) {
            detailUserId.textContent = row.dataset.userIdDisplay || '-';
        }

        if (detailEmail) {
            detailEmail.textContent =
                row.dataset.email || 'Not provided';
        }

        if (detailFaculty) {
            detailFaculty.textContent =
                row.dataset.faculty || 'Not provided';
        }

        if (detailPosition) {
            detailPosition.textContent =
                row.dataset.positionDisplay || 'Member';
        }

        if (detailAdmin) {
            detailAdmin.textContent = isAdmin ? 'Yes' : 'No';
        }

        if (detailMemberUserId) {
            detailMemberUserId.value =
                row.dataset.userIdDisplay || '';
        }

        originalMobileNumber =
            row.dataset.mobileNumber || '';

        if (detailMobile) {
            detailMobile.value = originalMobileNumber;
        }

        // Populate the President-only controls.

        updatePresidentMemberControls(row);

        // Always open in read-only mode.

        setMemberEditMode(false);

        memberModal.hidden = false;

        document.body.classList.add('modal-open');

        if (closeMemberModal) {
            closeMemberModal.focus();
        }

    }


    // =========================
    // CLOSE MEMBER DETAILS MODAL
    // =========================

    function closeMemberDetails() {

        if (!memberModal) return;

        memberModal.hidden = true;

        document.body.classList.remove('modal-open');

        setMemberEditMode(false);

        if (detailMobile) {
            detailMobile.value = originalMobileNumber;
        }

        originalMobileNumber = '';

    }


    // Only rows in the full member table open the modal.

    allMemberRows.forEach(row => {

        row.addEventListener('click', function () {
            openMemberModal(this);
        });

        row.addEventListener('keydown', function (e) {

            if (e.key === 'Enter' || e.key === ' ') {

                e.preventDefault();

                openMemberModal(this);

            }

        });

    });


    // =========================
    // EDIT MEMBER BUTTON
    // =========================

    if (editMemberButton) {

        editMemberButton.addEventListener('click', function () {

            setMemberEditMode(true);

        });

    }


    // =========================
    // CANCEL MOBILE EDITING
    // =========================

    if (cancelMemberEdit) {

        cancelMemberEdit.addEventListener('click', function () {

            if (detailMobile) {
                detailMobile.value = originalMobileNumber;
            }

            setMemberEditMode(false);

        });

    }


    // =========================
    // CLOSE MEMBER MODAL
    // =========================

    if (closeMemberModal) {

        closeMemberModal.addEventListener(
            'click',
            closeMemberDetails
        );

    }


    // Close modal when clicking outside the content.

    if (memberModal) {

        memberModal.addEventListener('click', function (e) {

            if (e.target === memberModal) {
                closeMemberDetails();
            }

        });

    }


    // =========================
    // VALIDATE MOBILE NUMBER
    // =========================

    if (memberMobileForm) {

        memberMobileForm.addEventListener('submit', function (e) {

            if (!detailMobile || detailMobile.disabled) {

                e.preventDefault();
                return;

            }

            const mobileNumber = detailMobile.value.trim();

            if (
                mobileNumber !== '' &&
                !/^[0-9+\-\s()]+$/.test(mobileNumber)
            ) {

                e.preventDefault();

                alert('Please enter a valid mobile number.');

                detailMobile.focus();

            }

        });

    }


    // =========================
    // PAST & CANCELLED EVENTS DROPDOWN
    // =========================

    const pastEventsToggle =
        document.getElementById('pastEventsToggle');

    const pastEventsContent =
        document.getElementById('pastEventsContent');


    function setPastEventsExpanded(expanded) {

        if (!pastEventsToggle || !pastEventsContent) return;

        pastEventsToggle.setAttribute(
            'aria-expanded',
            String(expanded)
        );

        pastEventsContent.hidden = !expanded;

    }


    if (pastEventsToggle && pastEventsContent) {

        pastEventsToggle.addEventListener('click', function () {

            const isExpanded =
                this.getAttribute('aria-expanded') === 'true';

            setPastEventsExpanded(!isExpanded);

        });

    }


    // =========================
    // SHARED EVENT SEARCH
    // =========================

    const eventSearch = document.getElementById('eventSearch');

    const activeEventsList =
        document.getElementById('activeEventsList');

    const pastEventsList =
        document.getElementById('pastEventsList');

    const eventNoResults =
        document.getElementById('eventNoResults');


    if (eventSearch) {

        eventSearch.addEventListener('input', function () {

            const searchValue =
                this.value.toLowerCase().trim();

            const eventLists = [
                activeEventsList,
                pastEventsList
            ];

            let totalVisibleEvents = 0;
            let pastEventMatches = false;


            eventLists.forEach((list, index) => {

                if (!list) return;

                const cards =
                    list.querySelectorAll('.event-card');

                cards.forEach(card => {

                    const eventName =
                        (card.dataset.eventName || '').toLowerCase();

                    const matches =
                        eventName.includes(searchValue);

                    card.style.display =
                        matches ? '' : 'none';

                    if (matches) {

                        totalVisibleEvents++;

                        if (index === 1) {
                            pastEventMatches = true;
                        }

                    }

                });

            });


            // Automatically expand past events if a matching
            // past or cancelled event is found.

            if (searchValue !== '' && pastEventMatches) {
                setPastEventsExpanded(true);
            }


            // Show one shared no-results message.

            if (eventNoResults) {

                eventNoResults.hidden =
                    totalVisibleEvents !== 0 ||
                    searchValue === '';

            }

        });

    }


    // =========================
    // DELETE EVENT CONFIRMATION
    // =========================

    const deleteModal =
        document.getElementById('deleteModal');

    const cancelDelete =
        document.getElementById('cancelDelete');

    const confirmDelete =
        document.getElementById('confirmDelete');


    let selectedDeleteForm = null;
    let isDeleting = false;

    const deleteForms =
        document.querySelectorAll('.delete-event-form');


    if (deleteModal && cancelDelete && confirmDelete) {

        // Open custom modal when Delete is clicked.

        deleteForms.forEach(form => {

            form.addEventListener('submit', function (e) {

                e.preventDefault();

                if (isDeleting) return;

                selectedDeleteForm = this;

                deleteModal.hidden = false;

            });

        });


        // Cancel deletion.

        cancelDelete.addEventListener('click', function () {

            if (isDeleting) return;

            deleteModal.hidden = true;
            selectedDeleteForm = null;

        });


        // Confirm deletion.

        confirmDelete.addEventListener('click', function () {

            if (!selectedDeleteForm || isDeleting) return;

            isDeleting = true;

            confirmDelete.disabled = true;
            confirmDelete.textContent = 'Deleting...';

            selectedDeleteForm.submit();

        });


        // Close modal when clicking outside the content.

        deleteModal.addEventListener('click', function (e) {

            if (e.target === deleteModal && !isDeleting) {

                deleteModal.hidden = true;
                selectedDeleteForm = null;

            }

        });


        // Close modal using Escape.

        document.addEventListener('keydown', function (e) {

            if (
                e.key === 'Escape' &&
                !deleteModal.hidden &&
                !isDeleting
            ) {

                deleteModal.hidden = true;
                selectedDeleteForm = null;

            }

        });

    }


    // =========================
    // FEEDBACK SEARCH
    // =========================

    const feedbackSearchForm =
        document.querySelector('.feedback-search');

    const feedbackSearchInput =
        feedbackSearchForm
            ? feedbackSearchForm.querySelector('input[name="feedback_search"]')
            : null;

    let feedbackSearchTimer = null;


    if (feedbackSearchInput && feedbackSearchForm) {

        feedbackSearchInput.addEventListener('input', function () {

            clearTimeout(feedbackSearchTimer);

            feedbackSearchTimer = setTimeout(() => {

                feedbackSearchForm.submit();

            }, 450);

        });

    }


    // =========================
    // FEEDBACK CONFIRMATION MODAL
    // =========================

    const feedbackConfirmModal =
        document.getElementById('feedbackConfirmModal');

    const feedbackConfirmTitle =
        document.getElementById('feedbackConfirmTitle');

    const feedbackConfirmMessage =
        document.getElementById('feedbackConfirmMessage');

    const feedbackConfirmIcon =
        document.getElementById('feedbackConfirmIcon');

    const feedbackConfirmSubmit =
        document.getElementById('feedbackConfirmSubmit');

    const feedbackActionForms =
        document.querySelectorAll('.feedback-action-form');

    const feedbackCancelButtons =
        document.querySelectorAll('[data-confirm-cancel]');


    let selectedFeedbackForm = null;
    let isProcessingFeedback = false;


    function closeFeedbackConfirmation() {

        if (
            !feedbackConfirmModal ||
            isProcessingFeedback
        ) {
            return;
        }

        feedbackConfirmModal.hidden = true;

        selectedFeedbackForm = null;

        document.body.classList.remove('modal-open');

    }


    function openFeedbackConfirmation(form) {

        if (!feedbackConfirmModal || !form) return;

        const action = form.dataset.confirmAction;

        selectedFeedbackForm = form;

        if (action === 'review') {

            if (feedbackConfirmTitle) {
                feedbackConfirmTitle.textContent =
                    'Mark Feedback as Reviewed?';
            }

            if (feedbackConfirmMessage) {
                feedbackConfirmMessage.textContent =
                    'The feedback will be marked as reviewed and the student will be notified.';
            }

            if (feedbackConfirmIcon) {

                feedbackConfirmIcon.innerHTML = `
                    <span class="material-symbols-outlined">
                        rate_review
                    </span>
                `;

                feedbackConfirmIcon.classList.remove('archive-confirm');
            }

            if (feedbackConfirmSubmit) {
                feedbackConfirmSubmit.textContent =
                    'Mark as Reviewed';

                feedbackConfirmSubmit.classList.remove(
                    'archive-confirm-btn'
                );
            }

        } else if (action === 'archive') {

            if (feedbackConfirmTitle) {
                feedbackConfirmTitle.textContent =
                    'Archive Feedback?';
            }

            if (feedbackConfirmMessage) {
                feedbackConfirmMessage.textContent =
                    'This feedback will be moved to the Archived tab.';
            }

            if (feedbackConfirmIcon) {

                feedbackConfirmIcon.innerHTML = `
                    <span class="material-symbols-outlined">
                        archive
                    </span>
                `;

                feedbackConfirmIcon.classList.add('archive-confirm');
            }

            if (feedbackConfirmSubmit) {
                feedbackConfirmSubmit.textContent = 'Archive';

                feedbackConfirmSubmit.classList.add(
                    'archive-confirm-btn'
                );
            }

        } else {

            return;

        }

        feedbackConfirmModal.hidden = false;

        document.body.classList.add('modal-open');

        if (feedbackConfirmSubmit) {
            feedbackConfirmSubmit.focus();
        }

    }


    // Intercept feedback action forms.

    feedbackActionForms.forEach(form => {

        form.addEventListener('submit', function (e) {

            e.preventDefault();

            if (isProcessingFeedback) return;

            openFeedbackConfirmation(this);

        });

    });


    // Cancel confirmation.

    feedbackCancelButtons.forEach(button => {

        button.addEventListener('click', function () {

            closeFeedbackConfirmation();

        });

    });


    // Confirm feedback action.

    if (feedbackConfirmSubmit) {

        feedbackConfirmSubmit.addEventListener('click', function () {

            if (
                !selectedFeedbackForm ||
                isProcessingFeedback
            ) {
                return;
            }

            isProcessingFeedback = true;

            feedbackConfirmSubmit.disabled = true;
            feedbackConfirmSubmit.textContent = 'Processing...';

            selectedFeedbackForm.submit();

        });

    }


    // Close confirmation when clicking the backdrop.

    if (feedbackConfirmModal) {

        feedbackConfirmModal.addEventListener('click', function (e) {

            if (
                e.target === feedbackConfirmModal &&
                !isProcessingFeedback
            ) {
                closeFeedbackConfirmation();
            }

        });

    }


    // Close feedback confirmation using Escape.

    document.addEventListener('keydown', function (e) {

        if (
            e.key === 'Escape' &&
            feedbackConfirmModal &&
            !feedbackConfirmModal.hidden &&
            !isProcessingFeedback
        ) {

            closeFeedbackConfirmation();

        }

    });

});
