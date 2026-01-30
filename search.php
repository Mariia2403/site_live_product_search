<?php
// Вказуємо браузеру, що відповідь буде HTML у кодуванні UTF-8
// Це потрібно для коректного відображення української мови
header('Content-Type: text/html; charset=utf-8');

// Потрібно для AJAX-запитів, щоб браузер не блокував відповідь
header('Access-Control-Allow-Origin: *');

$query = isset($_GET['q']) ? trim($_GET['q']) : '';

if (empty($query) || mb_strlen($query) < 2) {
    echo '<p class="info">Введіть мінімум 2 символи...</p>';
    exit;
}

// URL пошуку CityShop
$url = 'https://cityshop.ua/all-products?keyword=' . urlencode($query);

$ch = curl_init();
// Налаштовуємо параметри запиту
curl_setopt_array($ch, [
    // URL куди відправляємо запит
    CURLOPT_URL => $url,
    // Повернути результат як рядок, а не виводити на екран
    CURLOPT_RETURNTRANSFER => true,
    // Слідувати за редиректами (301, 302)
    // Якщо сайт перенаправляє на іншу адресу — йти туди
    CURLOPT_FOLLOWLOCATION => true,
    // Максимальний час виконання запиту (секунди)
    CURLOPT_TIMEOUT => 30,
    // Максимальний час на встановлення з'єднання
    CURLOPT_CONNECTTIMEOUT => 15,
    // Вимкнути перевірку SSL-сертифіката
    // (інакше може бути помилка на localhost)
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    // HTTP-заголовки запиту
    // Імітуємо звичайний браузер, щоб сайт не блокував запит
    CURLOPT_HTTPHEADER => [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
        'Accept-Language: uk-UA,uk;q=0.9,en;q=0.8',
        'Accept-Encoding: gzip, deflate',
        'Referer: https://cityshop.ua/'
    ],
    CURLOPT_ENCODING => 'gzip, deflate'
]);

// Виконуємо запит і отримуємо відповідь
$response = curl_exec($ch);
// Отримуємо HTTP-код відповіді
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
// Отримуємо текст помилки (якщо є)
$error = curl_error($ch);
// Закриваємо cURL-сесію (звільняємо ресурси)
curl_close($ch);

// Перевіряємо чи запит успішний
if ($response === false || $httpCode !== 200) {
    echo '<p class="error">Помилка підключення: ' . htmlspecialchars($error ?: "HTTP $httpCode") . '</p>';
    exit;
}

// ОБРОБКА РЕГУЛЯРНИМИ ВИРАЗАМИ


$response = preg_replace('/<header[^>]*>.*?<\/header>/is', '', $response);
$response = preg_replace('/<footer[^>]*>.*?<\/footer>/is', '', $response);
$response = preg_replace('/<nav[^>]*>.*?<\/nav>/is', '', $response);
$response = preg_replace('/<script[^>]*>.*?<\/script>/is', '', $response);
$response = preg_replace('/<style[^>]*>.*?<\/style>/is', '', $response);


// ПОШУК КАРТОК ТОВАРІВ
// Масив для збереження знайдених товарів
$products = [];

// Шукаємо блоки з класом "product_item"
// Це головний контейнер картки товару на CityShop
preg_match_all('/<div[^>]*class="[^"]*product_item[^"]*"[^>]*>(.*?)<\/div>\s*<\/div>\s*<\/div>\s*<\/div>/is', $response, $cards);

if (empty($cards[1])) {
    // Альтернативний патерн
    preg_match_all('/<div[^>]*class="[^"]*product_preview[^"]*"[^>]*>(.*?)<div[^>]*class="[^"]*product_item/is', $response, $cards);
}

// Якщо знайшли картки - парсимо кожну
if (!empty($cards[1])) {
    foreach ($cards[1] as $card) {
        $product = [];

        // Витягуємо зображення (data-src)
        if (preg_match('/data-src="([^"]+)"/i', $card, $imgMatch)) {
            $product['image'] = $imgMatch[1];
            // Додаємо домен якщо потрібно
            if (strpos($product['image'], 'http') !== 0) {
                $product['image'] = 'https://cityshop.ua' . $product['image'];
            }
        }

        // Витягуємо посилання на товар
        if (preg_match('/href="([^"]*\/products\/[^"]+)"/i', $card, $hrefMatch)) {
            $product['href'] = $hrefMatch[1];
            if (strpos($product['href'], 'http') !== 0) {
                $product['href'] = 'https://cityshop.ua' . $product['href'];
            }
        }

        // Витягуємо назву товару
        if (preg_match('/class="[^"]*product_preview__name_link[^"]*"[^>]*>([^<]+)/is', $card, $nameMatch)) {
            $product['title'] = trim(html_entity_decode($nameMatch[1], ENT_QUOTES, 'UTF-8'));
        }

        // Витягуємо ціну
        if (preg_match('/class="[^"]*fn_price[^"]*"[^>]*>([^<]+)/i', $card, $priceMatch)) {
            $product['price'] = trim($priceMatch[1]) . ' грн';
        }

        // Додаємо тільки якщо є назва
        if (!empty($product['title']) && mb_strlen($product['title']) > 5) {
            $products[] = $product;
        }
    }
}

// Якщо картки не знайдено - використовуємо простий патерн
if (empty($products)) {
    // Збираємо окремо: зображення, посилання, назви, ціни
    preg_match_all('/data-src="(https:\/\/cityshop\.ua\/files\/resized\/products\/[^"]+)"/i', $response, $images);
    preg_match_all('/<a[^>]*class="[^"]*product_preview__name_link[^"]*"[^>]*href="([^"]+)"[^>]*>([^<]+)/is', $response, $names, PREG_SET_ORDER);
    preg_match_all('/class="[^"]*fn_price[^"]*"[^>]*>([^<]+)/i', $response, $prices);

    foreach ($names as $index => $match) {
        $product = [
            'href' => 'https://cityshop.ua' . $match[1],
            'title' => trim(html_entity_decode($match[2], ENT_QUOTES, 'UTF-8')),
            'image' => isset($images[1][$index]) ? $images[1][$index] : '',
            'price' => isset($prices[1][$index]) ? trim($prices[1][$index]) . ' грн' : ''
        ];

        if (!empty($product['title'])) {
            $products[] = $product;
        }
    }
}
// ФОРМУВАННЯ HTML РЕЗУЛЬТАТУ


$count = 0;

if (!empty($products)) {
    echo '<div class="search-results">';

    foreach ($products as $product) {
        if ($count >= 15) break;

        $title = $product['title'];
        $href = $product['href'] ?? '#';
        $image = $product['image'] ?? '';
        $price = $product['price'] ?? '';

        // Підсвічуємо знайдений текст регулярним виразом
        $pattern = '/' . preg_quote($query, '/') . '/iu';
        $highlightedTitle = preg_replace($pattern, '<mark>$0</mark>', htmlspecialchars($title));

        echo '<div class="product-item">';

        // Зображення
        if ($image) {
            echo '<div class="product-image">';
            echo '<a href="' . htmlspecialchars($href) . '" target="_blank">';
            echo '<img src="' . htmlspecialchars($image) . '" alt="' . htmlspecialchars($title) . '" loading="lazy">';
            echo '</a>';
            echo '</div>';
        }

        // Інформація про товар
        echo '<div class="product-info">';
        echo '<h3><a href="' . htmlspecialchars($href) . '" target="_blank">' . $highlightedTitle . '</a></h3>';
        if ($price) {
            echo '<p class="price">' . htmlspecialchars($price) . '</p>';
        }
        echo '</div>';

        echo '</div>';
        $count++;
    }

    echo '</div>';
    echo '<p class="info">Знайдено товарів: ' . $count . '</p>';
} else {
    echo '<p class="info">Товарів за запитом "' . htmlspecialchars($query) . '" не знайдено</p>';
}
