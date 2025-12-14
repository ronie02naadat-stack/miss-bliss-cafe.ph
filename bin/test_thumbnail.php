<?php
// Simple helper to generate a thumbnail similar to the app's logic.
// Usage: php bin/test_thumbnail.php /full/path/to/image.jpg

if ($argc < 2) {
  echo "Usage: php bin/test_thumbnail.php /path/to/image.jpg\n";
  exit(1);
}
$src = $argv[1];
if (!is_file($src)) { echo "Source file not found: $src\n"; exit(2); }
if (!function_exists('imagecreatefromstring')) { echo "GD extension not available.\n"; exit(3); }
$img_data = @file_get_contents($src);
if ($img_data === false) { echo "Failed to read source file.\n"; exit(4); }
$src_img = @imagecreatefromstring($img_data);
if ($src_img === false) { echo "Could not parse image data.\n"; exit(5); }
$w = imagesx($src_img);
$h = imagesy($src_img);
$max_w = 400;
$new_w = $w > $max_w ? $max_w : $w;
$new_h = (int)round($h * ($new_w / $w));
$thumb_img = imagecreatetruecolor($new_w, $new_h);
imagealphablending($thumb_img, false);
imagesavealpha($thumb_img, true);
imagecopyresampled($thumb_img, $src_img, 0,0,0,0, $new_w, $new_h, $w, $h);
$thumb_dir = __DIR__ . '/../assets/menu_items/thumbs/';
if (!is_dir($thumb_dir)) mkdir($thumb_dir, 0755, true);
$thumb_path = $thumb_dir . 'test_thumb_' . time() . '.jpg';
if (imagejpeg($thumb_img, $thumb_path, 85)) {
  echo "Thumbnail created: " . $thumb_path . "\n";
} else {
  echo "Failed to write thumbnail.\n";
}
imagedestroy($src_img);
imagedestroy($thumb_img);
