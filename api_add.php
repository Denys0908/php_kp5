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

// Отримуємо сирі значення без приведення масивів до рядка
$rawName = $input['name'] ?? '';
$rawGroup = $input['group_name'] ?? '';
$rawGrade = $input['average_grade'] ?? '';

$name = '';
$groupName = '';
$gradeValue = 0.0;
$errors = [];

// 1. Валідація ПІБ (має бути саме рядком, не масивом і не числом)
if (!is_string($rawName)) {
    $errors[] = 'Поле ПІБ студента має бути текстовим рядком.';
} else {
    $name = trim($rawName);
    if ($name === '') {
        $errors[] = 'Введіть ПІБ студента.';
    } elseif (mb_strlen($name, 'UTF-8') > 150) {
        $errors[] = 'ПІБ студента не може перевищувати 150 символів.';
    }
}

// 2. Валідація групи (має бути саме рядком)
if (!is_string($rawGroup)) {
    $errors[] = 'Поле групи має бути текстовим рядком.';
} else {
    $groupName = trim($rawGroup);
    if ($groupName === '') {
        $errors[] = 'Введіть назву групи.';
    } elseif (mb_strlen($groupName, 'UTF-8') > 30) {
        $errors[] = 'Назва групи не може перевищувати 30 символів.';
    }
}

// 3. Валідація середнього балу (лише рядок або число, діапазон 0-100, округлення до 2 знаків)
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

// Якщо є помилки валідації — повертаємо HTTP-код 400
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
    // Додавання запису через підготовлений запит PDO
    $stmt = $pdo->prepare(
        'INSERT INTO students (name, group_name, average_grade)
         VALUES (:name, :group_name, :average_grade)'
    );
    $stmt->execute([
        ':name' => $name,
        ':group_name' => $groupName,
        ':average_grade' => $gradeValue,
    ]);

    $newId = (int) $pdo->lastInsertId();

    // Зчитуємо створений запис із БД для точного формату полів
    $selectStmt = $pdo->prepare(
        'SELECT id, name, group_name, average_grade FROM students WHERE id = :id'
    );
    $selectStmt->execute([':id' => $newId]);
    $createdStudent = $selectStmt->fetch();

    // Повертаємо доданий запис у JSON із кодом 201 Created
    http_response_code(201);
    echo json_encode($createdStudent, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('api_add error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => 'Помилка збереження студента в базі даних.'],
        JSON_UNESCAPED_UNICODE
    );
}
