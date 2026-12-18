<?php
require __DIR__ . '/inc/bootstrap.php';
header('Content-Type: application/manifest+json; charset=utf-8');
$shop = current_user() ? current_shop() : null;
echo json_encode([
    'name' => $shop ? $shop['name'] : brand(),
    'short_name' => mb_substr($shop ? $shop['name'] : brand(), 0, 12),
    'start_url' => './index.php',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#2d6fae',
    'theme_color' => '#2d6fae',
    'lang' => 'vi',
    'icons' => [
        ['src' => 'assets/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => 'assets/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
