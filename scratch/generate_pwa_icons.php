<?php
$srcPath = 'C:/Users/Susara Senaratne/.gemini/antigravity/brain/cb6e79c9-f2ce-4626-9664-abad2f160226/.user_uploaded/media_1796886604872_4f468ed0.png';
$iconsDir = dirname(__DIR__) . '/icons';
if (!is_dir($iconsDir)) {
    mkdir($iconsDir, 0775, true);
}

$src = imagecreatefrompng($srcPath);
if (!$src) {
    fwrite(STDERR, "Failed to load source PNG\n");
    exit(1);
}

$sw = imagesx($src);
$sh = imagesy($src);
$corner = imagecolorsforindex($src, imagecolorat($src, 0, 0));
echo "Source: {$sw}x{$sh}, corner=" . json_encode($corner) . "\n";

// 1. Generate PWA app icons (192x192 and 512x512) with clean white background and padding
foreach ([192, 512] as $size) {
    $dst = imagecreatetruecolor($size, $size);
    imagealphablending($dst, true);
    imagesavealpha($dst, true);

    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $size, $size, $white);

    $pad = (int) round($size * 0.10);
    $targetSize = $size - ($pad * 2);

    imagecopyresampled($dst, $src, $pad, $pad, 0, 0, $targetSize, $targetSize, $sw, $sh);
    imagepng($dst, $iconsDir . "/icon-{$size}.png", 6);
    imagedestroy($dst);
}

// 2. Generate transparent 256x256 logo.png for UI badges/headers/pills
$logoSize = 256;
$logo = imagecreatetruecolor($logoSize, $logoSize);
imagealphablending($logo, false);
imagesavealpha($logo, true);
$trans = imagecolorallocatealpha($logo, 0, 0, 0, 127);
imagefilledrectangle($logo, 0, 0, $logoSize, $logoSize, $trans);
imagealphablending($logo, true);

// Copy resized source onto transparent canvas
imagecopyresampled($logo, $src, 0, 0, 0, 0, $logoSize, $logoSize, $sw, $sh);

// Make near-white background pixels transparent if source wasn't already transparent
if ($corner['alpha'] === 0 && $corner['red'] > 240 && $corner['green'] > 240 && $corner['blue'] > 240) {
    imagealphablending($logo, false);
    for ($y = 0; $y < $logoSize; $y++) {
        for ($x = 0; $x < $logoSize; $x++) {
            $rgba = imagecolorsforindex($logo, imagecolorat($logo, $x, $y));
            if ($rgba['red'] > 242 && $rgba['green'] > 242 && $rgba['blue'] > 242) {
                imagesetpixel($logo, $x, $y, $trans);
            }
        }
    }
    imagealphablending($logo, true);
}

imagepng($logo, $iconsDir . '/logo.png', 6);
imagedestroy($logo);
imagedestroy($src);

echo "Generated icon-192.png, icon-512.png, and logo.png\n";
