<?php
/**
 * EduSync – Authenticated Mentor Meeting Photo Endpoint
 * Streams private meeting photographs only to authorized Mentor, HOD/Admin, or authorized Student.
 */
require_once __DIR__ . '/../../middleware/auth.php';

$user = requireAuth();
$photoId = (int)($_GET['id'] ?? 0);
if ($photoId <= 0) {
    http_response_code(400);
    exit('Invalid photo ID');
}

$db = getDBConnection();
$stmt = $db->prepare("
    SELECT p.*, mm.completion_status, mm.share_photos_with_student
    FROM mentor_meeting_photos p
    JOIN mentor_meetings mm ON p.meeting_id = mm.id
    WHERE p.id = ?
");
$stmt->execute([$photoId]);
$photo = $stmt->fetch();

if (!$photo) {
    http_response_code(404);
    exit('Photograph not found');
}

$role = strtolower($user['role_name'] ?? '');
$authorized = false;

if ($role === 'admin') {
    $authorized = true;
} elseif ($role === 'faculty') {
    $authorized = ((int)$photo['mentor_id'] === (int)($user['faculty_id'] ?? 0));
} elseif ($role === 'student') {
    $authorized = (
        (int)$photo['student_id'] === (int)($user['student_id'] ?? 0) &&
        $photo['completion_status'] === 'COMPLETED' &&
        (int)$photo['share_photos_with_student'] === 1
    );
}

if (!$authorized) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../../services/StorageService.php';

$relKey = 'mentor_photos/' . basename($photo['image_path']);
$filePath = __DIR__ . '/../../storage/mentor_photos/' . basename($photo['image_path']);

if (!StorageService::streamFile($relKey, $filePath, $photo['mime_type'], 'inline', $photo['original_filename'])) {
    http_response_code(404);
    exit('File missing');
}
exit;
