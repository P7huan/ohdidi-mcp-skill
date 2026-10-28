#!/usr/bin/env php
<?php
/**
 * Ohdidi MCP Pure Client-Side Image Optimizer & WebP Converter
 *
 * Chạy 100% độc lập phía máy trạm của AI Agent (Client-side).
 * Không phụ thuộc và không gọi bất kỳ code Backend Ohdidi nào.
 *
 * Chức năng:
 * 1. Tải ảnh từ link Google Drive / URL hoặc giải nén file .zip / quét thư mục cục bộ.
 * 2. Resize về kích thước chuẩn (max 1920px) và convert sang định dạng WebP (quality 82%).
 * 3. Xuất kết quả JSON chứa danh sách đường dẫn file .webp cục bộ (trong /tmp) và
 *    mảng payload Base64 (`data:image/webp;base64,...`) để AI Agent gửi thẳng lên
 *    MCP Tool `ohdidi_hosting_upload_images`.
 *
 * Cách dùng:
 *   php ~/.gemini/config/skills/ohdidi-mcp/scripts/process-images.php \
 *       --source="/path/to/photos.zip" \
 *       [--base64=1] \
 *       [--quality=82] \
 *       [--max-width=1920]
 */

if (PHP_SAPI !== 'cli') {
    die("Script chỉ chạy trên môi trường CLI.\n");
}

$options = getopt('', [
    'source:',
    'out::',
    'base64::',
    'quality::',
    'max-width::',
]);

if (empty($options['source'])) {
    fwrite(STDERR, "❌ Thiếu tham số --source (Đường dẫn file ZIP, thư mục ảnh, hoặc URL Google Drive).\n");
    exit(1);
}

$source        = trim($options['source']);
$quality       = isset($options['quality']) ? (int)$options['quality'] : 82;
$maxWidth      = isset($options['max-width']) ? (int)$options['max-width'] : 1920;
$includeBase64 = !isset($options['base64']) || ($options['base64'] !== '0' && $options['base64'] !== 'false');

$defaultOut = sys_get_temp_dir() . '/mcp_webp_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6);
$outDir     = !empty($options['out']) ? rtrim($options['out'], '/') : $defaultOut;
$workDir    = sys_get_temp_dir() . '/mcp_raw_' . uniqid();

@mkdir($outDir, 0777, true);
@mkdir($workDir, 0777, true);

/**
 * Tải file từ Google Drive hoặc URL trực tiếp về thư mục tạm trên máy Client
 */
function downloadSource(string $url, string $destDir): string
{
    // Nếu là Google Drive Folder -> thử dùng gdown nếu máy client có cài
    if (preg_match('#drive\.google\.com/drive/(?:u/\d+/)?folders/([a-zA-Z0-9_-]+)#', $url, $mFolder)) {
        $folderId = $mFolder[1];
        $gdown = trim((string)shell_exec('which gdown 2>/dev/null'));
        if ($gdown !== '') {
            $cmd = escapeshellcmd($gdown) . ' --folder ' . escapeshellarg("https://drive.google.com/drive/folders/{$folderId}") . ' -O ' . escapeshellarg($destDir) . ' 2>&1';
            shell_exec($cmd);
            return $destDir;
        }
        throw new RuntimeException("Link là Google Drive Folder (#{$folderId}). Hãy dùng Google Drive MCP plugin để tải file về trước hoặc cài đặt 'pip install gdown'.");
    }

    // Nếu là Google Drive File đơn lẻ (ZIP hoặc ảnh)
    if (preg_match('#drive\.google\.com/file/d/([a-zA-Z0-9_-]+)#', $url, $mFile) || preg_match('#[?&]id=([a-zA-Z0-9_-]+)#', $url, $mFile)) {
        $fileId = $mFile[1];
        $url = "https://drive.google.com/uc?export=download&id={$fileId}";
    }

    $tmpFile = $destDir . '/downloaded_' . uniqid();
    $cmd = 'curl -sL ' . escapeshellarg($url) . ' -o ' . escapeshellarg($tmpFile);
    shell_exec($cmd);

    if (!file_exists($tmpFile) || filesize($tmpFile) < 100) {
        throw new RuntimeException("Không thể tải dữ liệu từ URL: {$url}");
    }

    // Kiểm tra magic bytes PK\x03\x04 của file ZIP
    $fh = fopen($tmpFile, 'rb');
    $magic = fread($fh, 4);
    fclose($fh);

    if ($magic === "PK\x03\x04") {
        $zipFile = $tmpFile . '.zip';
        rename($tmpFile, $zipFile);
        return $zipFile;
    }

    // Kiểm tra MIME type ảnh
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $tmpFile);
    finfo_close($finfo);

    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/heic' => 'heic',
        'image/heif' => 'heif',
    ];
    if (isset($extMap[$mime])) {
        $imgFile = $tmpFile . '.' . $extMap[$mime];
        rename($tmpFile, $imgFile);
        return $imgFile;
    }

    throw new RuntimeException("File tải về không phải định dạng ZIP hoặc Ảnh hợp lệ (MIME: {$mime}). Kiểm tra quyền chia sẻ Public của Google Drive.");
}

/**
 * Quét đệ quy toàn bộ file ảnh trong thư mục tạm
 */
function scanImagesRecursive(string $dir): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) continue;
        $filename = $fileInfo->getFilename();
        if (strpos($filename, '._') === 0 || $filename === '.DS_Store' || strpos($fileInfo->getPathname(), '__MACOSX') !== false) {
            continue;
        }
        $ext = strtolower($fileInfo->getExtension());
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'heic', 'heif'], true)) {
            $files[] = $fileInfo->getPathname();
        }
    }
    natsort($files);
    return array_values($files);
}

/**
 * Chuyển đổi 1 file ảnh sang chuẩn WebP tối ưu ngay trên Client
 */
function convertToWebp(string $inputPath, string $outputPath, int $maxWidth = 1920, int $quality = 82): bool
{
    $ext = strtolower(pathinfo($inputPath, PATHINFO_EXTENSION));
    $workingInput = $inputPath;

    // Hỗ trợ ảnh HEIC/HEIF từ iPhone trên macOS
    if (in_array($ext, ['heic', 'heif'], true)) {
        $tmpJpg = $outputPath . '.tmp.jpg';
        shell_exec('sips -s format jpeg ' . escapeshellarg($inputPath) . ' --out ' . escapeshellarg($tmpJpg) . ' >/dev/null 2>&1');
        if (file_exists($tmpJpg) && filesize($tmpJpg) > 0) {
            $workingInput = $tmpJpg;
        }
    }

    // Ưu tiên 1: Sử dụng cwebp nếu có sẵn trên máy Client
    $cwebp = trim((string)shell_exec('which cwebp 2>/dev/null'));
    if ($cwebp !== '') {
        $imgSize = @getimagesize($workingInput);
        $resizeArg = '';
        if ($imgSize && isset($imgSize[0]) && $imgSize[0] > $maxWidth) {
            $resizeArg = "-resize {$maxWidth} 0 ";
        }
        $cmd = escapeshellcmd($cwebp) . " -quiet -q {$quality} {$resizeArg}" . escapeshellarg($workingInput) . " -o " . escapeshellarg($outputPath) . " 2>/dev/null";
        shell_exec($cmd);
        if (isset($tmpJpg) && file_exists($tmpJpg)) @unlink($tmpJpg);
        if (file_exists($outputPath) && filesize($outputPath) > 0) {
            return true;
        }
    }

    // Ưu tiên 2: Sử dụng PHP GD
    if (function_exists('imagewebp')) {
        $info = @getimagesize($workingInput);
        if ($info) {
            $mime = $info['mime'];
            $srcImg = null;
            if ($mime === 'image/jpeg') {
                $srcImg = @imagecreatefromjpeg($workingInput);
            } elseif ($mime === 'image/png') {
                $srcImg = @imagecreatefrompng($workingInput);
                if ($srcImg) {
                    imagepalettetotruecolor($srcImg);
                    imagealphablending($srcImg, true);
                    imagesavealpha($srcImg, true);
                }
            } elseif ($mime === 'image/webp') {
                $srcImg = @imagecreatefromwebp($workingInput);
            }

            if ($srcImg) {
                $w = imagesx($srcImg);
                $h = imagesy($srcImg);
                if ($w > $maxWidth) {
                    $newH = (int)round($h * ($maxWidth / $w));
                    $resized = imagescale($srcImg, $maxWidth, $newH, IMG_BICUBIC);
                    if ($resized) {
                        imagedestroy($srcImg);
                        $srcImg = $resized;
                    }
                }
                $ok = @imagewebp($srcImg, $outputPath, $quality);
                imagedestroy($srcImg);
                if (isset($tmpJpg) && file_exists($tmpJpg)) @unlink($tmpJpg);
                if ($ok && file_exists($outputPath) && filesize($outputPath) > 0) {
                    return true;
                }
            }
        }
    }

    if (isset($tmpJpg) && file_exists($tmpJpg)) @unlink($tmpJpg);
    return false;
}

try {
    // 1. Xác định nguồn dữ liệu
    $localSource = $source;
    if (preg_match('#^https?://#i', $source)) {
        $localSource = downloadSource($source, $workDir);
    }

    if (!file_exists($localSource)) {
        throw new RuntimeException("Không tìm thấy đường dẫn nguồn: {$localSource}");
    }

    $rawImages = [];
    if (is_dir($localSource)) {
        $rawImages = scanImagesRecursive($localSource);
    } elseif (strtolower(pathinfo($localSource, PATHINFO_EXTENSION)) === 'zip') {
        $extractDir = $workDir . '/extracted';
        @mkdir($extractDir, 0777, true);
        if (class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($localSource) === true) {
                $zip->extractTo($extractDir);
                $zip->close();
            } else {
                shell_exec('unzip -q ' . escapeshellarg($localSource) . ' -d ' . escapeshellarg($extractDir));
            }
        } else {
            shell_exec('unzip -q ' . escapeshellarg($localSource) . ' -d ' . escapeshellarg($extractDir));
        }
        $rawImages = scanImagesRecursive($extractDir);
    } else {
        $rawImages = [$localSource];
    }

    if (empty($rawImages)) {
        throw new RuntimeException("Không tìm thấy file hình ảnh hợp lệ nào trong nguồn cung cấp.");
    }

    // 2. Chuyển đổi toàn bộ sang WebP ngay trên Client
    $webpFiles = [];
    $mcpPayload = [];
    $totalSizeKb = 0;

    foreach ($rawImages as $idx => $imgPath) {
        $outName = sprintf('photo_%02d_%s.webp', $idx + 1, substr(md5($imgPath . microtime()), 0, 6));
        $outPath = $outDir . '/' . $outName;

        if (convertToWebp($imgPath, $outPath, $maxWidth, $quality)) {
            $webpFiles[] = $outPath;
            $sizeKb = round(filesize($outPath) / 1024, 1);
            $totalSizeKb += $sizeKb;

            if ($includeBase64) {
                $rawBytes = file_get_contents($outPath);
                $mcpPayload[] = [
                    'filename' => $outName,
                    'data'     => 'data:image/webp;base64,' . base64_encode($rawBytes)
                ];
            } else {
                $mcpPayload[] = $outPath;
            }
        }
    }

    // Dọn thư mục tạm giải nén
    shell_exec('rm -rf ' . escapeshellarg($workDir));

    if (empty($webpFiles)) {
        throw new RuntimeException("Quá trình chuyển đổi WebP thất bại cho tất cả ảnh.");
    }

    $output = [
        'success'       => true,
        'total_input'   => count($rawImages),
        'total_webp'    => count($webpFiles),
        'total_size_kb' => round($totalSizeKb, 1),
        'output_dir'    => $outDir,
        'webp_files'    => $webpFiles,
        'mcp_images'    => $mcpPayload,
    ];

    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
} catch (Throwable $e) {
    shell_exec('rm -rf ' . escapeshellarg($workDir));
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(1);    
}
