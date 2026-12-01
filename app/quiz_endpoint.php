<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
$code = quizCode($_GET['code'] ?? null);
$action = 'load';
try {
    if (!$code) {
        throw new DomainException('Перевірте код кімнати.');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        quizCheckCsrf();
        session_write_close();
        $action = textField('action', 40);
        quizLiveAction($code, $staff, $account, $action);
        echo '{"ok":true}';
    } else {
        session_write_close();
        echo json_encode(quizState($code, $staff, (int) $account['id']), JSON_THROW_ON_ERROR);
    }
} catch (DomainException $error) {
    if (http_response_code() < 400) {
        http_response_code(409);
    }
    echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code(500);
    if ($staff) {
        echo json_encode(['error' => quizTeacherError($error, $action)], JSON_THROW_ON_ERROR);
    } else {
        error_log((string) $error);
        echo '{"error":"Не вдалося завантажити стан вікторини."}';
    }
}
exit;
