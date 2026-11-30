<?php

namespace App\View;

/** Minecraft-style pixel icons on a 16x16 grid, as [colour, SVG path] layers drawn in order. */
final class PixelIcons
{
    public const ICONS = [
        'key' => [['#7a4a12', 'M2 5h5v1h1v4H7v1H2v-1H1V6h1z'], ['#f2b33d', 'M2 6h5v4H2z'], ['#3a2410', 'M3 7h2v2H3z'], ['#f2b33d', 'M8 7h7v2h-1v2h-1V9h-1v2h-1V9H8z'], ['#ffe08a', 'M2 6h4v1H2zM8 7h6v1H8z']],
        'vkey' => [['#1d7f76', 'M2 5h5v1h1v4H7v1H2v-1H1V6h1z'], ['#2fd1c1', 'M2 6h5v4H2z'], ['#0b302c', 'M3 7h2v2H3z'], ['#2fd1c1', 'M8 7h7v2h-1v2h-1V9h-1v2h-1V9H8z'], ['#b8fff7', 'M2 6h4v1H2zM8 7h6v1H8z']],
        'lkey' => [['#4b2a7a', 'M2 5h5v1h1v4H7v1H2v-1H1V6h1z'], ['#b48cff', 'M2 6h5v4H2z'], ['#231236', 'M3 7h2v2H3z'], ['#b48cff', 'M8 7h7v2h-1v2h-1V9h-1v2h-1V9H8z'], ['#e6d8ff', 'M2 6h4v1H2zM8 7h6v1H8z']],
        'check' => [['#55ff55', 'M12 4h2v2h-1v1h-1v1h-1v1h-1v1H9v1H8v1H6v-1H5V9H4V8H3V7h2v1h1v1h2V8h1V7h1V6h1V5h1z']],
        'clock' => [['#3d2f4e', 'M5 1h6v1h2v2h1v2h1v4h-1v2h-1v2h-2v1H5v-1H3v-2H2v-2H1V6h1V4h1V2h2z'], ['#ece6f5', 'M5 2h6v1h1v1h1v2h1v4h-1v2h-1v1h-1v1H5v-1H4v-1H3v-2H2V6h1V4h1V3h1z'], ['#261d31', 'M7 4h2v4h3v2H7z']],
        'flame' => [['#8a2b00', 'M7 1h2v2h1v2h1v1h1v2h1v4h-1v2h-1v1H5v-1H4v-2H3V8h1V6h1V5h1V3h1z'], ['#ff7300', 'M7 3h2v2h1v1h1v2h1v4h-1v1h-1v1H6v-1H5v-1H4V8h1V6h1V5h1z'], ['#ffcf7a', 'M7 8h2v1h1v3H9v1H7v-1H6V9h1z'], ['#fff3c9', 'M7 10h2v2H7z']],
        'trophy' => [['#7a4a12', 'M3 2h10v1h2v3h-1v1h-2v1h-1v2H9v2h2v2H5v-2h2v-2H6V8H5V7H3V6H2V3h1z'], ['#f2b33d', 'M4 3h8v4h-1v1h-1v1H6V8H5V7H4z'], ['#ffe08a', 'M5 3h2v3H5z'], ['#c98a1a', 'M6 12h4v1H6z']],
        'cube' => [['#54456a', 'M8 1l6 3v8l-6 3-6-3V4z'], ['#b3a7c2', 'M8 1l6 3-6 3-6-3z'], ['#7d6e93', 'M2 4l6 3v8l-6-3z'], ['#3d2f4e', 'M14 4v8l-6 3V7z']],
        'users' => [['#5b4a62', 'M2 2h5v6H2zM9 2h5v6H9z'], ['#e0b48a', 'M3 3h3v4H3zM10 3h3v4h-3z'], ['#3a2a1a', 'M3 3h3v1H3zM10 3h3v1h-3z'], ['#2fd1c1', 'M1 9h7v5H1z'], ['#ff9a3c', 'M8 9h7v5H8z'], ['#1d7f76', 'M1 13h7v1H1z'], ['#c95200', 'M8 13h7v1H8z']],
        'star' => [['#7a4a12', 'M7 1h2v3h1v1h5v2h-1v1h-1v1h-1v2h1v3h-2v-1H9v-1H7v1H6v1H4v-3h1V9H4V8H3V7H2V5h5V4h1z'], ['#f2b33d', 'M7 2h2v3h1v1h4v1h-1v1h-1v1h-1v3h1v1h-1v-1H9v-1H7v1H6v1H5v-1h1V9H5V8H4V7H3V6h4V5h1z'], ['#ffe08a', 'M7 3h1v4H7zM4 6h3v1H4z']],
        'crate' => [['#5a3a1a', 'M1 3h14v11H1z'], ['#a8743a', 'M2 4h12v9H2z'], ['#5a3a1a', 'M2 8h12v1H2zM7 4h2v9H7z'], ['#d9a560', 'M2 4h12v1H2z'], ['#c0c0c0', 'M7 7h2v3H7z']],
        'search' => [['#b3a7c2', 'M5 2h4v1h1v1h1v4h-1v1H9v1H5V9H4V8H3V4h1V3h1z'], ['#2a1d2c', 'M5 3h4v1h1v4H9v1H5V8H4V4h1z'], ['#7d6e93', 'M10 10h1v1h1v1h1v1h1v1h-1v-1h-1v-1h-1v-1h-1z'], ['#7d6e93', 'M11 10h1v1h1v1h1v2h-2v-1h-1v-1h-1v-1h1z']],
        'image' => [['#5a3a1a', 'M1 2h14v12H1z'], ['#7cc8f2', 'M2 3h12v10H2z'], ['#ffe08a', 'M10 4h2v2h-2z'], ['#4caf50', 'M2 10h2V9h2v1h2V8h2v1h2v1h2v3H2z'], ['#2e7d32', 'M2 12h12v1H2z']],
        'scroll' => [['#e8d9b5', 'M3 2h10v12H3z'], ['#a8743a', 'M2 1h12v2H2zM2 13h12v2H2z'], ['#6b5a40', 'M5 5h6v1H5zM5 7h6v1H5zM5 9h4v1H5z']],
        'chart' => [['#8f7d8a', 'M1 14h14v1H1z'], ['#ff9a3c', 'M2 9h3v5H2z'], ['#ffcf7a', 'M6 4h3v10H6z'], ['#2fd1c1', 'M10 7h3v7h-3z']],
        'info' => [['#1d7f76', 'M5 0h6v1h2v1h1v1h1v2h1v6h-1v2h-1v1h-1v1h-2v1H5v-1H3v-1H2v-1H1v-2H0V5h1V3h1V2h1V1h2z'], ['#2fd1c1', 'M5 1h6v1h2v1h1v2h1v6h-1v2h-1v1h-2v1H5v-1H3v-1H2v-2H1V5h1V3h1V2h2z'], ['#0b302c', 'M7 3h2v2H7zM6 6h3v5h1v2H6v-2h1V7H6z']],
        'warn' => [['#7a4a12', 'M7 1h2v2H7zM6 3h4v2H6zM5 5h6v2H5zM4 7h8v2H4zM3 9h10v2H3zM2 11h12v2H2zM1 13h14v2H1z'], ['#f2b33d', 'M7 3h2v2H7zM6 5h4v2H6zM5 7h6v2H5zM4 9h8v2H4zM3 11h10v2H3zM2 13h12v1H2z'], ['#3a2410', 'M7 6h2v4H7zM7 11h2v2H7z']],
        'cross' => [['#7a1010', 'M5 0h6v1h2v1h1v1h1v2h1v6h-1v2h-1v1h-1v1h-2v1H5v-1H3v-1H2v-1H1v-2H0V5h1V3h1V2h1V1h2z'], ['#ff4d4d', 'M5 1h6v1h2v1h1v2h1v6h-1v2h-1v1h-2v1H5v-1H3v-1H2v-2H1V5h1V3h1V2h2z'], ['#3a1010', 'M6 3h4v1h2v2h1v4h-1v2h-2v1H6v-1H4v-2H3V6h1V4h2z'], ['#ff4d4d', 'M4 4h2v2H4zM5 5h2v2H5zM6 6h2v2H6zM7 7h2v2H7zM8 8h2v2H8zM9 9h2v2H9zM10 10h2v2h-2z']],
        'tree' => [['#8f7d8a', 'M7 5h2v3H7zM3 8h10v1H3zM3 9h1v2H3zM12 9h1v2h-1z'], ['#ff9a3c', 'M6 1h4v4H6z'], ['#2fd1c1', 'M1 11h4v4H1z'], ['#b48cff', 'M11 11h4v4h-4z']],
    ];
}
