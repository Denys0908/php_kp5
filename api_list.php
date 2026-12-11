<?php

// Вимикаємо HTML-вивід помилок і задаємо формат відповіді JSON (UTF-8)
error_reporting(E_ALL);
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

// Перевіряємо тип параметра пошуку q до виклику trim() (захист від ?q[]=1)
$query = '';
if (isset($_GET['q'])) {
    if (!is_string($_GET['q'])) {
        http_response_code(400);
        echo json_encode(
            ['error' => 'Параметр пошуку q має бути рядком.'],
            JSON_UNESCAPED_UNICODE
        );
        exit;
    }
    $query = trim($_GET['q']);
}

// Підключаємо з'єднання PDO (require замість require_once, щоб завжди отримати $pdo)
$pdo = require __DIR__ . '/db.php';

try {
    if ($query !== '') {
        // Екрануємо спецсимволи LIKE (%, _, \), щоб вони шукалися як звичайний текст
        $escapedQuery = addcslashes($query, '%_\\');

        // Фільтрація студентів за назвою групи через підготовлений запит (Варіант 11)
        $stmt = $pdo->prepare(
            'SELECT id, name, group_name, average_grade
             FROM students
             WHERE group_name LIKE :q
             ORDER BY id ASC'
        );
        $stmt->execute([':q' => '%' . $escapedQuery . '%']);
    } else {
        // Вибірка всіх записів таблиці students
        $stmt = $pdo->query(
            'SELECT id, name, group_name, average_grade
             FROM students
             ORDER BY id ASC'
        );
    }

    $rows = $stmt->fetchAll();

    // Повертаємо JSON-масив зі збереженням кирилиці у читабельному вигляді
    echo json_encode($rows, JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    error_log('api_list error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(
        ['error' => 'Помилка отримання списку студентів.'],
        JSON_UNESCAPED_UNICODE
    );
}
