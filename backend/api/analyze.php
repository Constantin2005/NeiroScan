<?php
// ========== КРИТИЧЕСКИ ВАЖНО: ОТКЛЮЧАЕМ БУФЕРИЗАЦИЮ ==========
// PHP по умолчанию накапливает вывод в буфер перед отправкой.
// При длительных запросах (нейросеть отвечает 30-60 сек) буфер может не отправиться.
// ob_end_clean() очищает и отключает ВСЕ уровни буферизации.
while (ob_get_level()) {
    ob_end_clean();
}
// X-Accel-Buffering: no запрещает буферизацию на уровне веб-сервера (Apache/nginx).
// Без этого ответ может "застрять" и не дойти до клиента вовремя.
header('X-Accel-Buffering: no');

// ========== УВЕЛИЧИВАЕМ ТАЙМАУТ ==========
// По умолчанию PHP-скрипт выполняется максимум 30 секунд.
// Нейросеть может отвечать дольше, поэтому даём 5 минут (300 секунд).
set_time_limit(300);
ini_set('max_execution_time', 300);

// ========== ЗАГОЛОВКИ ==========
// Говорим браузеру, что ответ будет в формате JSON с кодировкой UTF-8.
header('Content-Type: application/json; charset=utf-8');
// Разрешаем запросы с ЛЮБОГО домена (нужно для разработки, в production — ограничить).
header('Access-Control-Allow-Origin: *');
// Разрешаем методы POST и OPTIONS.
header('Access-Control-Allow-Methods: POST, OPTIONS');
// Разрешаем заголовок Content-Type в запросах.
header('Access-Control-Allow-Headers: Content-Type');

// ========== PREFLIGHT ==========
// Браузер перед отправкой POST-запроса может отправить "предварительный" OPTIONS-запрос.
// Мы просто отвечаем 200 OK и завершаем скрипт, не выполняя основную логику.
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    // ========== ПОЛУЧАЕМ ДАННЫЕ ==========
    // php://input — это сырое тело запроса (то, что отправил Vue).
    // json_decode превращает JSON-строку в PHP-массив.
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Проверяем, что поле 'content' присутствует (текст резюме).
    if (!isset($input['content'])) {
        throw new Exception('Отсутствует поле content');
    }
    
    $targetText = $input['content'];
    
    // ========== ШАГ 1: ИЗВЛЕЧЕНИЕ ДАННЫХ ИЗ РЕЗЮМЕ ==========
    // Готовим данные для отправки в Python-сервер (server.py).

    $data = [
        'content' => $targetText
    ];
    if (!empty($input['vacancy'])) {
        $data['vacancy_text'] = $input['vacancy'];
    }  
    $jsonData = json_encode($data, JSON_UNESCAPED_UNICODE);  // Флаг оставляет русские буквы как есть, без \uXXXX
    
    // Инициализируем cURL — библиотеку для HTTP-запросов.
    $ch = curl_init('http://127.0.0.1:12345/message/');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,                              // Метод POST
        CURLOPT_POSTFIELDS => $jsonData,                   // Тело запроса (JSON)
        CURLOPT_RETURNTRANSFER => true,                    // Возвращать ответ как строку, а не выводить на экран
        CURLOPT_HTTPHEADER => [                            // Заголовки запроса
            'Content-Type: application/json',
            'Content-Length: ' . strlen($jsonData)         // Явно указываем длину (хороший тон)
        ],
        CURLOPT_TIMEOUT => 300,                            // Максимальное время выполнения запроса (5 минут)
        CURLOPT_CONNECTTIMEOUT => 5                        // Таймаут на подключение (5 секунд)
    ]);
    
    // Выполняем запрос и получаем ответ от Python.
    $pythonResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);     // HTTP-код ответа (200, 500 и т.д.)
    $curlError = curl_error($ch);                          // Текст ошибки cURL, если была
    curl_close($ch);                                       // Закрываем соединение
    
    // Обрабатываем ошибки cURL.
    if ($curlError) {
        throw new Exception("Ошибка соединения с Python (извлечение): $curlError");
    }
    
    // Проверяем, что Python ответил успешно.
    if ($httpCode !== 200) {
        throw new Exception("Python (извлечение) вернул HTTP $httpCode");
    }
    
    // Декодируем JSON-ответ от Python в PHP-массив.
    $extractResult = json_decode($pythonResponse, true);
    
    // Проверяем, что JSON был валидным.
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception("Ошибка парсинга JSON от Python: " . json_last_error_msg());
    }
    
    // ========== ШАГ 2: ОЦЕНКА СООТВЕТСТВИЯ (если есть вакансия) ==========
    
    // Если пользователь ввёл вакансию — отправляем запрос на оценку.
    /*if (!empty($input['vacancy'])) {
        $matchData = json_encode([
            'resume_text' => $targetText,
            'vacancy_text' => $input['vacancy']
        ], JSON_UNESCAPED_UNICODE);
        
        // Второй Python-сервер (match_server.py) на порту 12346.
        $ch = curl_init('http://127.0.0.1:12346/match/');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $matchData,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Content-Length: ' . strlen($matchData)
            ],
            CURLOPT_TIMEOUT => 300,
            CURLOPT_CONNECTTIMEOUT => 5
        ]);
        
        $matchResponse = curl_exec($ch);
        $matchHttpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $matchCurlError = curl_error($ch);
        curl_close($ch);
        
        // Если запрос успешен — сохраняем результат.
        if (!$matchCurlError && $matchHttpCode === 200) {
            $matchResult = json_decode($matchResponse, true);
        }
    }*/
    
    // ========== ФОРМИРУЕМ ФИНАЛЬНЫЙ ОТВЕТ ==========
    $response = [
        'isloaded' => true,
        'message' => 'Файл успешно обработан',
        'data' => $extractResult
    ];
        
    // Отправляем JSON-ответ клиенту (Vue).
    // JSON_UNESCAPED_UNICODE — русские буквы как есть.
    // JSON_PRETTY_PRINT — красивое форматирование с отступами (для отладки).
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    // Если на любом этапе произошла ошибка — возвращаем 500 и сообщение.
    http_response_code(500);
    echo json_encode([
        'isloaded' => false,
        'message' => 'Ошибка: ' . $e->getMessage(),
        'data' => null
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
?>