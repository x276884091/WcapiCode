<?php
/**
 * 生成滑动验证码背景图片
 * 运行方式：php generate_bg.php
 * 将在当前目录生成 6 张 310x155 的背景图
 */
$width = 310;
$height = 155;
$count = 6;
$dir = __DIR__;

$themes = [
    ['sky'   => [[70, 130, 180], [135, 206, 250], [255, 255, 255]]],
    ['forest'=> [[34, 139, 34], [50, 205, 50], [144, 238, 144]]],
    ['sunset'=> [[255, 99, 71], [255, 165, 0], [255, 215, 0]]],
    ['ocean' => [[0, 105, 148], [0, 150, 199], [72, 209, 204]]],
    ['purple'=> [[75, 0, 130], [138, 43, 226], [216, 191, 216]]],
    ['autumn'=> [[139, 69, 19], [210, 105, 30], [244, 164, 96]]],
];

for ($i = 0; $i < $count; $i++) {
    $img = imagecreatetruecolor($width, $height);
    $colors = $themes[$i % count($themes)];
    $palette = array_values($colors)[0];

    // 渐变背景
    for ($y = 0; $y < $height; $y++) {
        $ratio = $y / $height;
        $idx = (int)($ratio * (count($palette) - 1));
        $next = min($idx + 1, count($palette) - 1);
        $localRatio = ($ratio * (count($palette) - 1)) - $idx;
        
        $r = (int)($palette[$idx][0] + ($palette[$next][0] - $palette[$idx][0]) * $localRatio);
        $g = (int)($palette[$idx][1] + ($palette[$next][1] - $palette[$idx][1]) * $localRatio);
        $b = (int)($palette[$idx][2] + ($palette[$next][2] - $palette[$idx][2]) * $localRatio);
        
        $color = imagecolorallocate($img, $r, $g, $b);
        imageline($img, 0, $y, $width, $y, $color);
    }

    // 添加随机图形增加复杂度
    for ($j = 0; $j < 8; $j++) {
        $cx = mt_rand(0, $width);
        $cy = mt_rand(0, $height);
        $cr = mt_rand(15, 50);
        $alpha = imagecolorallocatealpha($img, mt_rand(180, 255), mt_rand(180, 255), mt_rand(180, 255), mt_rand(70, 100));
        imagefilledellipse($img, $cx, $cy, $cr, $cr, $alpha);
    }

    // 添加一些线条
    for ($j = 0; $j < 3; $j++) {
        $lineColor = imagecolorallocatealpha($img, mt_rand(200, 255), mt_rand(200, 255), mt_rand(200, 255), mt_rand(80, 100));
        imageline($img, mt_rand(0, $width), mt_rand(0, $height), mt_rand(0, $width), mt_rand(0, $height), $lineColor);
    }

    $filename = $dir . '/bg_' . ($i + 1) . '.jpg';
    imagejpeg($img, $filename, 85);
    imagedestroy($img);
    echo "Generated: $filename\n";
}

echo "Done! Generated $count background images.\n";
