<?php

class AnimePencilArtConverter {
    private $image;
    private $width;
    private $height;
    
    public function __construct($imagePath) {
        if (!extension_loaded('gd')) {
            throw new Exception("Расширение GD не установлено.");
        }
        
        if (!file_exists($imagePath)) {
            throw new Exception("Изображение не найдено: " . $imagePath);
        }
        
        // Загружаем изображение
        $imageType = IMAGETYPE_JPEG;
        switch ($imageType) {
            case IMAGETYPE_JPEG:
                $this->image = imagecreatefromjpeg($imagePath);
                break;
            case IMAGETYPE_PNG:
                $this->image = imagecreatefrompng($imagePath);
                break;
            case IMAGETYPE_GIF:
                $this->image = imagecreatefromgif($imagePath);
                break;
            default:
                throw new Exception("Неподдерживаемый формат изображения");
        }
        
        if (!$this->image) {
            throw new Exception("Не удалось загрузить изображение");
        }
        
        $this->width = imagesx($this->image);
        $this->height = imagesy($this->image);
    }
    
    /**
     * Основная функция: аниме-пастеризация + карандашная обводка
     */
    public function createAnimePencilArt($colorLevels = 8, $outlineIntensity = 2, $outlineColor = 'black', $saturation = 1.3,$skin = 80,$shadow = 90,$min_s=1,$min_l=255) {
        set_time_limit(60);
        
        // 1. Создаем аниме-пастеризацию
        $animeColors = $this->createAnimePosterization($colorLevels, $saturation,$skin,$shadow,$min_s,$min_l);
        
        // 2. Создаем карандашную обводку
        $pencilOutline = $this->createPencilOutline($outlineIntensity);
        
        // 3. Накладываем обводку на пастеризованное изображение
        $finalArt = $this->combineOutlineWithColors($animeColors, $pencilOutline, $outlineColor);
        
        // Освобождаем память
        imagedestroy($animeColors);
        imagedestroy($pencilOutline);
        
        return $finalArt;
    }
    
    /**
     * Аниме-пастеризация с яркими цветами
     */
    private function createAnimePosterization($levels = 8, $saturation = 1.3,$skin,$shadow,$min_s,$min_l) {
        $posterized = imagecreatetruecolor($this->width, $this->height);
        $step = 255 / ($levels - 1);
        
        for ($x = 0; $x < $this->width; $x++) {
            for ($y = 0; $y < $this->height; $y++) {
                $rgb = imagecolorat($this->image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb  & 0xFF;
               
                // Переводим в HSV для управления насыщенностью
                list($h, $s, $v) = $this->rgbToHsv($r, $g, $b);
                if($h>200){
                    $h = min(255,$h+20);
                }
                // Увеличиваем насыщенность для аниме-стиля
                $s = min($min_s, $s * $saturation);
                
                // Обратно в RGB
                list($r, $g, $b) = $this->hsvToRgb($h, $s, $v);
                
                // Пастеризация (уменьшение цветов)
                $r = round($r / $step) * $step;
                $g = round($g / $step) * $step;
                $b = round($b / $step) * $step;
                if($r>230){
                    $g = min($min_l,$g+$skin);
                    $b = min($min_l,$b+$skin);
                }
                if($r==$g){
                    $r = max(1,$r-$shadow);
                    $g = max(1,$g-$shadow);
                    $b = max(1,$b-$shadow);
                }
                // Усиление цветов для аниме-стиля
                list($r, $g, $b) = $this->enhanceAnimeColors($r, $g, $b);
                
                $color = imagecolorallocate($posterized, $r, $g, $b);
                imagesetpixel($posterized, $x, $y, $color);
            }
        }
        
        return $posterized;
    }
    
    /**
     * Создает карандашную обводку
     */
    private function createPencilOutline($intensity = 2) {
        $grayImage = $this->convertToGrayscale();
        $edges = $this->detectEdgesSobel($grayImage, $intensity);
        
        // Инвертируем для черных линий на белом фоне
        $outline = $this->invertColors($edges);
        
        imagedestroy($grayImage);
        imagedestroy($edges);
        
        return $outline;
    }
    
    /**
     * Накладывает обводку на цветное изображение
     */
    private function combineOutlineWithColors($colorImage, $outlineImage, $outlineColor = 'black') {
        $result = imagecreatetruecolor($this->width, $this->height);
        
        // Определяем цвет обводки
        if ($outlineColor === 'dark') {
            $outlineR = 50; $outlineG = 50; $outlineB = 50;
        } elseif ($outlineColor === 'brown') {
            $outlineR = 101; $outlineG = 67; $outlineB = 33;
        } else { // black
            $outlineR = 0; $outlineG = 0; $outlineB = 0;
        }
        
        for ($x = 0; $x < $this->width; $x++) {
            for ($y = 0; $y < $this->height; $y++) {
                $rgbColor = imagecolorat($colorImage, $x, $y);
                $rgbOutline = imagecolorat($outlineImage, $x, $y);
                
                $outlineValue = $rgbOutline & 0xFF;
                
                // Если это контур (темная область в outline), используем цвет обводки
                if ($outlineValue < 100) {
                    // Плавное смешивание в зависимости от силы контура
                    $blendFactor = (100 - $outlineValue) / 100;
                    
                    $rColor = ($rgbColor >> 16) & 0xFF;
                    $gColor = ($rgbColor >> 8) & 0xFF;
                    $bColor = $rgbColor & 0xFF;
                    
                    // Смешиваем цвет обводки с исходным цветом
                    $r = $rColor * (1 - $blendFactor * 0.7) + $outlineR * ($blendFactor * 0.7);
                    $g = $gColor * (1 - $blendFactor * 0.7) + $outlineG * ($blendFactor * 0.7);
                    $b = $bColor * (1 - $blendFactor * 0.7) + $outlineB * ($blendFactor * 0.7);
                    
                    $color = imagecolorallocate($result, $r, $g, $b);
                } else {
                    // Используем исходный цвет
                    $color = $rgbColor;
                }
                
                imagesetpixel($result, $x, $y, $color);
            }
        }
        
        return $result;
    }
    
    /**
     * Улучшает цвета для аниме-стиля
     */
    private function enhanceAnimeColors($r, $g, $b) {
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        
        // Для серых цветов добавляем оттенок
        if ($delta < 40) {
            if ($max > 200) { // Светлые тоны
                $r = min(255, $r * 1.1);
                $g = min(255, $g * 1.1);
                $b = min(255, $b * 1.05);
            } elseif ($max < 100) { // Темные тоны
                $r = max(0, $r * 0.9);
                $g = max(0, $g * 0.9);
                $b = max(0, $b * 0.9);
            }
        } else {
            // Усиливаем доминирующий цвет
            if ($max == $r) {
                $r = min(255, $r * 1.15);
            } elseif ($max == $g) {
                $g = min(255, $g * 1.15);
            } else {
                $b = min(255, $b * 1.15);
            }
        }
        
        return [(int)$r, (int)$g, (int)$b];
    }
    
    /**
     * Конвертирует в градации серого
     */
    private function convertToGrayscale() {
        $grayImage = imagecreatetruecolor($this->width, $this->height);
        
        for ($x = 0; $x < $this->width; $x++) {
            for ($y = 0; $y < $this->height; $y++) {
                $rgb = imagecolorat($this->image, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                
                $gray = (int)(0.299 * $r + 0.587 * $g + 0.114 * $b);
                $grayColor = imagecolorallocate($grayImage, $gray, $gray, $gray);
                imagesetpixel($grayImage, $x, $y, $grayColor);
            }
        }
        
        return $grayImage;
    }
    
    /**
     * Обнаружение краев оператором Собеля
     */
    private function detectEdgesSobel($grayImage, $intensity = 3) {
        $edges = imagecreatetruecolor($this->width, $this->height);
        $black = imagecolorallocate($edges, 0, 0, 0);
        imagefill($edges, 0, 0, $black);
        
        $gx = [[-1, 0, 1], [-2, 0, 2], [-1, 0, 1]];
        $gy = [[-1, -2, -1], [0, 0, 0], [1, 2, 1]];
        
        for ($x = 1; $x < $this->width - 1; $x++) {
            for ($y = 1; $y < $this->height - 1; $y++) {
                
                $pixelGx = 0;
                $pixelGy = 0;
                
                for ($i = -1; $i <= 1; $i++) {
                    for ($j = -1; $j <= 1; $j++) {
                        $pixelX = $x + $i;
                        $pixelY = $y + $j;
                        
                        $rgb = imagecolorat($grayImage, $pixelX, $pixelY);
                        $gray = $rgb & 0xFF;
                        
                        $pixelGx += $gray * $gx[$i + 1][$j + 1];
                        $pixelGy += $gray * $gy[$i + 1][$j + 1];
                    }
                }
                
                $magnitude = sqrt($pixelGx * $pixelGx + $pixelGy * $pixelGy);
                $magnitude = min(255, $magnitude * $intensity);
                
                $edgeColor = imagecolorallocate($edges, $magnitude, $magnitude, $magnitude);
                imagesetpixel($edges, $x, $y, $edgeColor);
            }
        }
        
        return $edges;
    }
    
    /**
     * Инвертирует цвета
     */
    private function invertColors($image) {
        $inverted = imagecreatetruecolor($this->width, $this->height);
        
        for ($x = 0; $x < $this->width; $x++) {
            for ($y = 0; $y < $this->height; $y++) {
                $rgb = imagecolorat($image, $x, $y);
                $value = $rgb & 0xFF;
                $invertedValue = 255 - $value;
                $color = imagecolorallocate($inverted, $invertedValue, $invertedValue, $invertedValue);
                imagesetpixel($inverted, $x, $y, $color);
            }
        }
        
        return $inverted;
    }
    
    /**
     * RGB to HSV conversion
     */
    private function rgbToHsv($r, $g, $b) {
        $r = $r / 255;
        $g = $g / 255;
        $b = $b / 255;
        
        $max = max($r, $g, $b);
        $min = min($r, $g, $b);
        $delta = $max - $min;
        
        $v = $max;
        
        if ($delta == 0) {
            $h = 0;
            $s = 0;
        } else {
            $s = $delta / $max;
            
            if ($r == $max) {
                $h = ($g - $b) / $delta;
            } elseif ($g == $max) {
                $h = 2 + ($b - $r) / $delta;
            } else {
                $h = 4 + ($r - $g) / $delta;
            }
            
            $h *= 60;
            if ($h < 0) $h += 360;
        }
        
        return [$h, $s, $v];
    }
    
    /**
     * HSV to RGB conversion
     */
    private function hsvToRgb($h, $s, $v) {
        if ($s == 0) {
            $r = $g = $b = $v * 255;
            return [$r, $g, $b];
        }
        
        $h /= 60;
        $i = floor($h);
        $f = $h - $i;
        $p = $v * (1 - $s);
        $q = $v * (1 - $s * $f);
        $t = $v * (1 - $s * (1 - $f));
        
        switch ($i) {
            case 0: $r = $v; $g = $t; $b = $p; break;
            case 1: $r = $q; $g = $v; $b = $p; break;
            case 2: $r = $p; $g = $v; $b = $t; break;
            case 3: $r = $p; $g = $q; $b = $v; break;
            case 4: $r = $t; $g = $p; $b = $v; break;
            default: $r = $v; $g = $p; $b = $q; break;
        }
        
        return [$r * 255, $g * 255, $b * 255];
    }
    
    /**
     * Сохраняет изображение
     */
    public function saveImage($image, $outputPath, $quality = 90) {
        $extension = strtolower(pathinfo($outputPath, PATHINFO_EXTENSION));
        
        $dir = dirname($outputPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        
        switch ($extension) {
            case 'jpg':
            case 'jpeg':
                imagejpeg($image, $outputPath, $quality);
                break;
            case 'png':
                imagepng($image, $outputPath);
                break;
            case 'gif':
                imagegif($image, $outputPath);
                break;
            default:
                throw new Exception("Неподдерживаемый формат: " . $extension);
        }
    }
    
    public function __destruct() {
        if ($this->image) {
            imagedestroy($this->image);
        }
    }
}

// Пример использования
set_time_limit(60);
ini_set('memory_limit', '512M');

try {
    $inputFile = 'input.jpg';
    
    if (!file_exists($inputFile)) {
        die("Создайте файл input.jpg в той же папке");
    }
    
    echo "Создаем аниме-арт\n";
    
    $converter = new AnimePencilArtConverter($inputFile);
    
    // Разные варианты настроек
    if($_POST){
    $color_lvl = $_POST['color_lvl'];
    $out_line = $_POST['out_line'];
    $out_line_color = $_POST['out_line_color'];
    $saturation = $_POST['saturation'];
    $skin = $_POST['skin'];
    $shadow = $_POST['shadow'];
    $min_s = $_POST['min_s'];
    $min_l = $_POST['min_l'];

    $art1 = $converter->createAnimePencilArt(
        $color_lvl, 
        $out_line,
        $out_line_color,
        $saturation,
        $skin,
        $shadow,
        $min_s,
        $min_l);
    $converter->saveImage($art1, 'out.jpg', 95);
    imagedestroy($art1);
        echo "
        <img src='out.jpg'>
        ";
}
    
} catch (Exception $e) {
    echo "Ошибка: " . $e->getMessage() . "\n";
}

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
</head>
<body>
    <form method="post">
    <input name='color_lvl' type="range" min="2" max="50">
    <input name='out_line' type="range" min="0.1" max="10.0">
    <input name='out_line_color' type="text" >
    <input name='saturation' type="range" min="0.1" max="3">
    <input name='skin' type="range" min="1" max="100">
    <input name='shadow'type="range" min="1" max="100">
    <input name='min_s'type="range" min="0.1" max="1.0">
    <input name='min_l'type="range" min="230" max="255">
    <button type="submit">send</button>
    </form>
    
</body>
</html>
