
<?php

require_once __DIR__ . '/notification_functions.php';


/* ========================================
   CHECK COMMITTEE ADMIN ACCESS
======================================== */

function comAppIsClubAdmin($pdo, $userId, $clubId)
{
    $sql = "
        SELECT 1
        FROM membership
        WHERE user_id = :user_id
          AND club_id = :club_id
          AND membership_status = 'Enrolled'
          AND is_admin = TRUE
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_id' => $userId,
        ':club_id' => $clubId
    ]);

    return (bool) $stmt->fetchColumn();
}


/* ========================================
   GET APPLICATION DETAILS
======================================== */

function comAppGetApplication($pdo, $applicationId, $clubId)
{
    $sql = "
        SELECT
            a.application_id,
            a.user_id,
            a.club_id,
            a.application_type,
            a.application_status,
            a.mobile_number,
            u.name,
            u.faculty
        FROM application a
        JOIN users u
            ON a.user_id = u.user_id
        WHERE a.application_id = :application_id
          AND a.club_id = :club_id
        LIMIT 1
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':application_id' => $applicationId,
        ':club_id' => $clubId
    ]);

    return $stmt->fetch(PDO::FETCH_ASSOC);
}


/* ========================================
   REJECT APPLICATION
======================================== */

function comAppRejectApplication($pdo, $userId, $clubId, $applicationId)
{
    try {
        $pdo->beginTransaction();

        if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
            throw new Exception('You do not have permission to manage this club.');
        }

        $stmt = $pdo->prepare("
            SELECT
                a.application_id,
                a.user_id,
                a.application_status,
                c.club_name
            FROM application a
            JOIN club c
                ON a.club_id = c.club_id
            WHERE a.application_id = :application_id
              AND a.club_id = :club_id
            FOR UPDATE OF a
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        if ($application['application_status'] !== 'Pending') {
            throw new Exception('This application has already been processed.');
        }

        $stmt = $pdo->prepare("
            UPDATE application
            SET application_status = 'Rejected'
            WHERE application_id = :application_id
              AND club_id = :club_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        // Cancel an interview if it has not yet been completed.
        $stmt = $pdo->prepare("
            UPDATE interview
            SET interview_status = 'Cancelled'
            WHERE application_id = :application_id
              AND interview_status IN ('Pending', 'Scheduled')
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Mark outstanding interview requirements as failed.
        $stmt = $pdo->prepare("
            UPDATE application_position
            SET interview_status = 'Failed'
            WHERE application_id = :application_id
              AND interview_status IN ('Required', 'Pending')
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Notify the applicant.
        createNotification(
            $pdo,
            $application['user_id'],
            'APPLICATION',
            'Application Update',
            'Your application to ' . $application['club_name'] . ' has been rejected.',
            null
        );

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Application rejected successfully.'
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}


/* ========================================
   ACCEPT NORMAL MEMBER APPLICATION
======================================== */

function comAppAcceptMemberApplication($pdo, $userId, $clubId, $applicationId)
{
    try {
        $pdo->beginTransaction();

        if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
            throw new Exception('You do not have permission to manage this club.');
        }

        $stmt = $pdo->prepare("
            SELECT
                a.application_id,
                a.user_id,
                a.application_type,
                a.application_status,
                a.mobile_number,
                c.club_name
            FROM application a
            JOIN club c
                ON a.club_id = c.club_id
            WHERE a.application_id = :application_id
              AND a.club_id = :club_id
            FOR UPDATE OF a
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        if ($application['application_status'] !== 'Pending') {
            throw new Exception('This application has already been processed.');
        }

        if ($application['application_type'] !== 'Member') {
            throw new Exception('This is not a normal member application.');
        }

        // Create or reactivate the membership.
        $stmt = $pdo->prepare("
            INSERT INTO membership (
                user_id,
                club_id,
                position_id,
                membership_type,
                join_date,
                membership_status,
                is_admin,
                mobile_number
            )
            VALUES (
                :user_id,
                :club_id,
                NULL,
                'member',
                CURRENT_DATE,
                'Enrolled',
                FALSE,
                :mobile_number
            )
            ON CONFLICT (user_id, club_id)
            DO UPDATE SET
                position_id = NULL,
                membership_type = 'member',
                join_date = CURRENT_DATE,
                membership_status = 'Enrolled',
                mobile_number = EXCLUDED.mobile_number
        ");

        $stmt->execute([
            ':user_id' => $application['user_id'],
            ':club_id' => $clubId,
            ':mobile_number' => $application['mobile_number']
        ]);

        // Update application status.
        $stmt = $pdo->prepare("
            UPDATE application
            SET application_status = 'Accepted'
            WHERE application_id = :application_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Notify the applicant.
        createNotification(
            $pdo,
            $application['user_id'],
            'APPLICATION',
            'Application Update',
            'Your application to ' . $application['club_name'] . ' has been accepted. You have been accepted as a club member.',
            null
        );

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Applicant accepted as a member.'
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}


/* ========================================
   SEND COMMITTEE APPLICATION FOR INTERVIEW
======================================== */

function comAppCreateInterview($pdo, $userId, $clubId, $applicationId)
{
    try {
        $pdo->beginTransaction();

        if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
            throw new Exception('You do not have permission to manage this club.');
        }

        $stmt = $pdo->prepare("
            SELECT
                a.application_id,
                a.user_id,
                a.application_type,
                a.application_status,
                c.club_name
            FROM application a
            JOIN club c
                ON a.club_id = c.club_id
            WHERE a.application_id = :application_id
              AND a.club_id = :club_id
            FOR UPDATE OF a
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        if ($application['application_status'] !== 'Pending') {
            throw new Exception('This application has already been processed.');
        }

        if ($application['application_type'] !== 'Committee') {
            throw new Exception('Only committee applications can be sent for interview.');
        }

        // Check the positions selected by the applicant.
        $stmt = $pdo->prepare("
            SELECT
                ap.position_id,
                p.position_name,
                COALESCE(p.interview_required, FALSE) AS interview_required
            FROM application_position ap
            JOIN position p
                ON ap.position_id = p.position_id
            WHERE ap.application_id = :application_id
              AND p.club_id = :club_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $positions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$positions) {
            throw new Exception('No valid committee positions were found for this application.');
        }

        $requiresInterview = false;

        foreach ($positions as $position) {
            if ($position['interview_required']) {
                $requiresInterview = true;
                break;
            }
        }

        if (!$requiresInterview) {
            throw new Exception('None of the selected positions require an interview. You can accept the applicant directly into a position.');
        }

        // Prevent duplicate interview records.
        $stmt = $pdo->prepare("
            SELECT interview_id
            FROM interview
            WHERE application_id = :application_id
            LIMIT 1
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        if ($stmt->fetchColumn()) {
            throw new Exception('An interview record already exists for this application.');
        }

        // Create an interview record.
        $stmt = $pdo->prepare("
            INSERT INTO interview (
                application_id,
                interview_status
            )
            VALUES (
                :application_id,
                'Pending'
            )
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Update interview requirements for each selected position.
        $stmt = $pdo->prepare("
            UPDATE application_position ap
            SET interview_status = CASE
                WHEN COALESCE(p.interview_required, FALSE) = TRUE
                    THEN 'Pending'
                ELSE 'Not Required'
            END
            FROM position p
            WHERE ap.position_id = p.position_id
              AND ap.application_id = :application_id
              AND p.club_id = :club_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        // Notify the applicant.
        createNotification(
            $pdo,
            $application['user_id'],
            'INTERVIEW',
            'Interview Required',
            'Your committee application to ' . $application['club_name'] . ' has been selected to proceed to the interview stage. Please check your application for further details.',
            null
        );

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Committee application sent for interview.'
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}


/* ========================================
   ACCEPT COMMITTEE APPLICATION
======================================== */

function comAppAcceptCommitteeApplication(
    $pdo,
    $userId,
    $clubId,
    $applicationId,
    $positionId
) {
    try {
        $pdo->beginTransaction();

        if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
            throw new Exception('You do not have permission to manage this club.');
        }

        $stmt = $pdo->prepare("
            SELECT
                a.application_id,
                a.user_id,
                a.application_type,
                a.application_status,
                a.mobile_number,
                c.club_name
            FROM application a
            JOIN club c
                ON a.club_id = c.club_id
            WHERE a.application_id = :application_id
              AND a.club_id = :club_id
            FOR UPDATE OF a
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        if ($application['application_status'] !== 'Pending') {
            throw new Exception('This application has already been processed.');
        }

        if ($application['application_type'] !== 'Committee') {
            throw new Exception('This is not a committee application.');
        }

        // The chosen position must belong to this club
        // and must have been selected by the applicant.
        $stmt = $pdo->prepare("
            SELECT
                p.position_id,
                p.position_name,
                COALESCE(p.interview_required, FALSE) AS interview_required
            FROM application_position ap
            JOIN position p
                ON ap.position_id = p.position_id
            WHERE ap.application_id = :application_id
              AND ap.position_id = :position_id
              AND p.club_id = :club_id
            LIMIT 1
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':position_id' => $positionId,
            ':club_id' => $clubId
        ]);

        $position = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$position) {
            throw new Exception('The selected position is not valid for this application.');
        }

        // Only require a completed interview when the chosen
        // position has interview_required set to TRUE.
        if ($position['interview_required']) {
            $stmt = $pdo->prepare("
                SELECT interview_status
                FROM interview
                WHERE application_id = :application_id
                LIMIT 1
                FOR UPDATE
            ");

            $stmt->execute([
                ':application_id' => $applicationId
            ]);

            $interviewStatus = $stmt->fetchColumn();

            if ($interviewStatus !== 'Completed') {
                throw new Exception('The interview must be completed before accepting the applicant into this position.');
            }
        }

        // Add or reactivate committee membership.
        $stmt = $pdo->prepare("
            INSERT INTO membership (
                user_id,
                club_id,
                position_id,
                membership_type,
                join_date,
                membership_status,
                is_admin,
                mobile_number
            )
            VALUES (
                :user_id,
                :club_id,
                :position_id,
                'committee',
                CURRENT_DATE,
                'Enrolled',
                FALSE,
                :mobile_number
            )
            ON CONFLICT (user_id, club_id)
            DO UPDATE SET
                position_id = EXCLUDED.position_id,
                membership_type = 'committee',
                join_date = CURRENT_DATE,
                membership_status = 'Enrolled',
                mobile_number = EXCLUDED.mobile_number
        ");

        $stmt->execute([
            ':user_id' => $application['user_id'],
            ':club_id' => $clubId,
            ':position_id' => $positionId,
            ':mobile_number' => $application['mobile_number']
        ]);

        // Update the application.
        $stmt = $pdo->prepare("
            UPDATE application
            SET application_status = 'Accepted'
            WHERE application_id = :application_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Mark the selected position as passed when an interview
        // was required. Other outstanding choices are marked failed.
        $stmt = $pdo->prepare("
            UPDATE application_position
            SET interview_status = CASE
                WHEN position_id = :position_id
                     AND :interview_required = TRUE
                    THEN 'Passed'
                WHEN position_id <> :position_id
                     AND interview_status IN ('Required', 'Pending')
                    THEN 'Failed'
                ELSE interview_status
            END
            WHERE application_id = :application_id
        ");

        $stmt->execute([
            ':position_id' => $positionId,
            ':interview_required' => $position['interview_required'] ? 'true' : 'false',
            ':application_id' => $applicationId
        ]);

        // Notify the applicant of the exact position assigned.
        createNotification(
            $pdo,
            $application['user_id'],
            'APPLICATION',
            'Application Update',
            'Your application to ' . $application['club_name'] . ' has been accepted. You have been assigned the position of ' . $position['position_name'] . '.',
            null
        );

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Applicant accepted into the selected committee position.'
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}


/* ========================================
   ACCEPT COMMITTEE APPLICANT AS NORMAL MEMBER
======================================== */

function comAppAcceptAsNormalMember($pdo, $userId, $clubId, $applicationId)
{
    try {
        $pdo->beginTransaction();

        if (!comAppIsClubAdmin($pdo, $userId, $clubId)) {
            throw new Exception('You do not have permission to manage this club.');
        }

        $stmt = $pdo->prepare("
            SELECT
                a.application_id,
                a.user_id,
                a.application_type,
                a.application_status,
                a.mobile_number,
                c.club_name
            FROM application a
            JOIN club c
                ON a.club_id = c.club_id
            WHERE a.application_id = :application_id
              AND a.club_id = :club_id
            FOR UPDATE OF a
        ");

        $stmt->execute([
            ':application_id' => $applicationId,
            ':club_id' => $clubId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found.');
        }

        if ($application['application_status'] !== 'Pending') {
            throw new Exception('This application has already been processed.');
        }

        if ($application['application_type'] !== 'Committee') {
            throw new Exception('This is not a committee application.');
        }

        // Accept the applicant as a normal member instead.
        $stmt = $pdo->prepare("
            INSERT INTO membership (
                user_id,
                club_id,
                position_id,
                membership_type,
                join_date,
                membership_status,
                is_admin,
                mobile_number
            )
            VALUES (
                :user_id,
                :club_id,
                NULL,
                'member',
                CURRENT_DATE,
                'Enrolled',
                FALSE,
                :mobile_number
            )
            ON CONFLICT (user_id, club_id)
            DO UPDATE SET
                position_id = NULL,
                membership_type = 'member',
                join_date = CURRENT_DATE,
                membership_status = 'Enrolled',
                mobile_number = EXCLUDED.mobile_number
        ");

        $stmt->execute([
            ':user_id' => $application['user_id'],
            ':club_id' => $clubId,
            ':mobile_number' => $application['mobile_number']
        ]);

        $stmt = $pdo->prepare("
            UPDATE application
            SET application_status = 'Accepted'
            WHERE application_id = :application_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // No committee position was assigned.
        $stmt = $pdo->prepare("
            UPDATE application_position
            SET interview_status = CASE
                WHEN interview_status IN ('Required', 'Pending')
                    THEN 'Failed'
                ELSE interview_status
            END
            WHERE application_id = :application_id
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Cancel an interview that is still pending or scheduled.
        $stmt = $pdo->prepare("
            UPDATE interview
            SET interview_status = 'Cancelled'
            WHERE application_id = :application_id
              AND interview_status IN ('Pending', 'Scheduled')
        ");

        $stmt->execute([
            ':application_id' => $applicationId
        ]);

        // Notify the applicant that they were accepted as a member.
        createNotification(
            $pdo,
            $application['user_id'],
            'APPLICATION',
            'Application Update',
            'Your committee application to ' . $application['club_name'] . ' has been accepted. You have been accepted as a normal club member instead of a committee member.',
            null
        );

        $pdo->commit();

        return [
            'success' => true,
            'message' => 'Applicant accepted as a normal member.'
        ];

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        return [
            'success' => false,
            'message' => $e->getMessage()
        ];
    }
}

?>
