<?php

// Вимикаємо HTML-вивід помилок і задаємо формат відповіді JSON (UTF-8)
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

// Дозволяємо лише POST-запити
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(
        ['error' => 'Метод не підтримується. Використовуйте POST.'],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Зчитуємо дані з JSON-тіла (php://input) або зі звичайного $_POST
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($contentType, 'application/json') !== false) {
    $rawBody = file_get_contents('php://input');
    $jsonData = json_decode($rawBody, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($jsonData)) {
        http_response_code(400);
        echo json_encode(
            ['error' => 'Некоректний формат JSON або кодування UTF-8 у тілі запиту.'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    $input = $jsonData;
} else {
    $input = $_POST;
}

// Отримуємо сирі значення без небезпечного приведення масивів
$rawId = $input['id'] ?? null;
$rawGrade = $input['average_grade'] ?? '';

$id = 0;
$gradeValue = 0.0;
$errors = [];

// 1. Валідація id: приймаємо лише ціле додатне число або рядок із самих цифр
if (is_int($rawId)) {
    $id = $rawId;
} elseif (is_string($rawId) && ctype_digit(trim($rawId))) {
    $id = (int) trim($rawId);
}

if ($id <= 0) {
    $errors[] = 'Некоректний ID студента.';
}

// 2. Валідація середнього балу (лише рядок або число, діапазон 0-100, округлення до 2 знаків)
if (!is_string($rawGrade) && !is_int($rawGrade) && !is_float($rawGrade)) {
    $errors[] = 'Середній бал має бути числом (від 0 до 100).';
} else {
    $normalizedGrade = str_replace(',', '.', trim((string) $rawGrade));
    if ($normalizedGrade === '' || !is_numeric($normalizedGrade)) {
        $errors[] = 'Середній бал має бути числом (від 0 до 100).';
    } else {
        $gradeValue = (float) $normalizedGrade;
        if ($gradeValue < 0 || $gradeValue > 100) {
            $errors[] = 'Середній бал має бути в межах від 0 до 100.';
        } else {
            $gradeValue = round($gradeValue, 2);
        }
    }
}

if (!empty($errors)) {
    http_response_code(400);
    echo json_encode(
        ['error' => implode(' ', $errors), 'errors' => $errors],
        JSON_UNESCAPED_UNICODE
    );
    exit;
}

// Підключаємо з'єднання PDO з базою даних
$pdo = require __DIR__ . '/db.php';

try {
    // Перевіряємо, чи існує студент із переданим id
    $checkStmt = $pdo->prepare('SELECT id FROM students WHERE id = :id');
    $checkStmt->execute([':id' => $id]);

    if ($checkStmt->fetch() === false) {
        http_response_code(404);
        echo json_encode(
            ['error' => 'Студента з таким ID не знайдено.'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }

    // Оновлюємо середній бал через підготовлений запит PDO (Варіант 11)
    $stmt = $pdo->prepare(
        'UPDATE students SET average_grade = :average_grade WHERE id = :id'
    );
    $stmt->execute([
        ':average_grade' => $gradeValue,
        ':id' => $id,
    ]);

    // Повертаємо оновлений запис у форматі JSON
    $selectStmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade FROM students WHERE id = :id'
    );
    $selectStmt->execute([':id' => $id]);
    $updatedStudent = $selectStmt->fetch();

    http_response_code(200);
    echo json_encode($updatedStudent, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('api_update error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => 'Помилка оновлення середнього балу в базі даних.'],
        JSON_UNESCAPED_UNICODE
    );
}
