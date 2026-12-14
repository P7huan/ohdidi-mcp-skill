#!/usr/bin/env php
<?php
/**
 * Ohdidi MCP Pure Client-Side Image Optimizer & WebP Converter (PHP 7.3+, macOS / Windows / Linux)
 *
 * Chạy 100% độc lập phía máy trạm của AI Agent (Client-side).
 * Không phụ thuộc và không gọi bất kỳ code Backend Ohdidi nào.
 *
 * Chức năng:
 * 1. Tải ảnh/ZIP từ link Google Drive công khai (file đơn lẻ, file ZIP lớn, hoặc cả thư mục Drive
 *    không cần cài gdown), URL HTTPS trực tiếp, file .zip cục bộ, hoặc thư mục cục bộ.
 * 2. Giải nén ZIP bằng ZipArchive thuần PHP (tương thích Windows/macOS), resize max 1920px & convert WebP.
 * 3. Xuất JSON chứa `mcp_images` (`data:image/webp;base64,...`) và tự chia sẵn `batch_01.json`,
 *    `batch_02.json`... theo `--batch-size` (mặc định 10 ảnh/đợt) để AI gửi lên `ohdidi_hosting_upload_images`.
 *
 * Cách dùng:
 *   php ~/.gemini/config/skills/ohdidi-mcp/scripts/process-images.php \
 *       --source="<DRIVE_FOLDER_OR_FILE_OR_LOCAL_ZIP_OR_DIR>" \
 *       [--base64=1] [--quality=82] [--max-width=1920] \
 *       [--batch-size=10] [--offset=0] [--limit=0]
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
    'batch-size::',
    'offset::',
    'limit::',
]);

if (empty($options['source'])) {
    fwrite(STDERR, "❌ Thiếu tham số --source (Đường dẫn file ZIP, thư mục ảnh, hoặc URL Google Drive).\n");
    exit(1);
}

$source        = trim((string)$options['source']);
$quality       = isset($options['quality']) ? max(40, min(100, (int)$options['quality'])) : 82;
$maxWidth      = isset($options['max-width']) ? max(320, (int)$options['max-width']) : 1920;
$includeBase64 = !isset($options['base64']) || ($options['base64'] !== '0' && $options['base64'] !== 'false');
$batchSize     = isset($options['batch-size']) ? max(1, min(40, (int)$options['batch-size'])) : 10;
$offset        = isset($options['offset']) ? max(0, (int)$options['offset']) : 0;
$limit         = isset($options['limit']) ? max(0, (int)$options['limit']) : 0;

$defaultOut = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mcp_webp_' . date('Ymd_His') . '_' . substr(md5(uniqid('', true)), 0, 6);
$outDir     = !empty($options['out']) ? rtrim((string)$options['out'], "/\\") : $defaultOut;
$workDir    = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'mcp_raw_' . uniqid('', true);

@mkdir($outDir, 0777, true);
@mkdir($workDir, 0777, true);

/**
 * Xóa đệ quy thư mục tạm (tương thích cả Windows & macOS/Linux)
 */
function removeDirectoryRecursive(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $items = @scandir($dir);
    if (!is_array($items)) {
        return;
    }
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($path) && !is_link($path)) {
            removeDirectoryRecursive($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

/**
 * Trích xuất Google Drive Folder ID hoặc File ID
 */
function extractGoogleDriveFolderId(string $url): ?string
{
    if (preg_match('#drive\.google\.com/drive/(?:u/\d+/)?(?:mobile/)?folders/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        return $m[1];
    }
    return null;
}

function extractGoogleDriveFileId(string $url): ?string
{
    if (preg_match('#drive\.google\.com/file/d/([a-zA-Z0-9_-]+)#i', $url, $m)) {
        return $m[1];
    }
    if (preg_match('~drive\.google\.com/(?:open|uc)\b[^#]*[?&]id=([a-zA-Z0-9_-]+)~i', $url, $m)) {
        return $m[1];
    }
    if (preg_match('~drive\.usercontent\.google\.com/download\b[^#]*[?&]id=([a-zA-Z0-9_-]+)~i', $url, $m)) {
        return $m[1];
    }
    return null;
}

/**
 * Tải URL về file tạm bằng PHP cURL (hỗ trợ redirect + đọc header Content-Type)
 */
function httpDownloadToFile(string $url, string $destFile, int $timeoutSec = 60): array
{
    if (function_exists('curl_init')) {
        $fp = @fopen($destFile, 'wb');
        if (!$fp) {
            throw new RuntimeException("Không thể tạo tệp tạm để tải dữ liệu: {$destFile}");
        }
        $contentType = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 8,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeoutSec,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; OhdidiMcpClient/2.0)',
            CURLOPT_FILE           => $fp,
            CURLOPT_HEADERFUNCTION => function ($res, $headerLine) use (&$contentType) {
                if (stripos($headerLine, 'Content-Type:') === 0) {
                    $contentType = trim(substr($headerLine, 13));
                }
                return strlen($headerLine);
            },
        ]);
        $ok = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $finalUrl = (string)curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fp);

        if (!$ok) {
            throw new RuntimeException("Lỗi tải URL ({$url}): {$err}");
        }
        return [
            'http_code'    => $httpCode,
            'content_type' => $contentType,
            'final_url'    => $finalUrl,
        ];
    }

    $ctx = stream_context_create([
        'http' => [
            'timeout'       => $timeoutSec,
            'follow_location' => 1,
            'header'        => "User-Agent: Mozilla/5.0 (compatible; OhdidiMcpClient/2.0)\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        throw new RuntimeException("Không thể tải URL (thiếu php-curl và stream thất bại): {$url}");
    }
    file_put_contents($destFile, $raw);
    return [
        'http_code'    => 200,
        'content_type' => '',
        'final_url'    => $url,
    ];
}

/**
 * Chuẩn hóa tên file theo magic bytes (ZIP / JPG / PNG / WebP / GIF / BMP / HEIC)
 */
function classifyDownloadedFile(string $tmpFile, string $originalUrl): string
{
    if (!file_exists($tmpFile) || filesize($tmpFile) < 12) {
        throw new RuntimeException("Tệp tải về rỗng hoặc quá nhỏ từ URL: {$originalUrl}");
    }

    $fh = fopen($tmpFile, 'rb');
    $head = (string)fread($fh, 16);
    fclose($fh);

    if (substr($head, 0, 4) === "PK\x03\x04") {
        $zipFile = $tmpFile . '.zip';
        rename($tmpFile, $zipFile);
        return $zipFile;
    }

    $ext = '';
    if (substr($head, 0, 3) === "\xFF\xD8\xFF") {
        $ext = 'jpg';
    } elseif (substr($head, 0, 8) === "\x89PNG\r\n\x1a\n") {
        $ext = 'png';
    } elseif (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP') {
        $ext = 'webp';
    } elseif (substr($head, 0, 6) === 'GIF87a' || substr($head, 0, 6) === 'GIF89a') {
        $ext = 'gif';
    } elseif (substr($head, 0, 2) === 'BM') {
        $ext = 'bmp';
    } elseif (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string)finfo_file($finfo, $tmpFile) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
            'image/bmp'  => 'bmp',
            'image/heic' => 'heic',
            'image/heif' => 'heif',
        ];
        if (isset($extMap[$mime])) {
            $ext = $extMap[$mime];
        }
    }

    if ($ext !== '') {
        $imgFile = $tmpFile . '.' . $ext;
        rename($tmpFile, $imgFile);
        return $imgFile;
    }

    throw new RuntimeException("Tệp tải về không phải ZIP hoặc ảnh hợp lệ ({$originalUrl}). Hãy kiểm tra quyền chia sẻ công khai \"Bất kỳ ai có đường liên kết\".");
}

/**
 * Tải 1 file từ Google Drive (hỗ trợ vượt trang xác nhận quét virus cho file/ZIP lớn) hoặc URL trực tiếp
 */
function downloadSingleRemoteFile(string $url, string $destDir, string $prefix = 'dl_'): string
{
    $fileId = extractGoogleDriveFileId($url);
    $downloadUrl = $fileId !== null
        ? 'https://drive.usercontent.google.com/download?id=' . urlencode($fileId) . '&export=download&confirm=t'
        : $url;

    $tmpFile = $destDir . DIRECTORY_SEPARATOR . $prefix . substr(md5($url . uniqid('', true)), 0, 8);
    $res = httpDownloadToFile($downloadUrl, $tmpFile, 90);

    if (strpos($res['final_url'], 'accounts.google.com') !== false) {
        @unlink($tmpFile);
        throw new RuntimeException('Liên kết Google Drive chưa bật chia sẻ công khai ("Bất kỳ ai có đường liên kết").');
    }
    if ($res['http_code'] >= 400) {
        @unlink($tmpFile);
        throw new RuntimeException("Không thể tải tệp từ URL (HTTP {$res['http_code']}).");
    }

    // Kiểm tra nếu Google Drive trả về HTML xác nhận tải file lớn (<256KB)
    $size = file_exists($tmpFile) ? (int)filesize($tmpFile) : 0;
    if ($size > 0 && $size < 262144 && stripos($res['content_type'], 'text/html') !== false) {
        $html = (string)@file_get_contents($tmpFile);
        if (stripos($html, 'accounts.google.com') !== false || stripos($html, 'ServiceLogin') !== false) {
            @unlink($tmpFile);
            throw new RuntimeException('Liên kết Google Drive yêu cầu đăng nhập. Vui lòng bật quyền chia sẻ công khai.');
        }
        if (preg_match('#action="(https://drive\.usercontent\.google\.com/download[^"]*)"#i', $html, $mAction)) {
            $confirmUrl = html_entity_decode($mAction[1], ENT_QUOTES, 'UTF-8');
            $queryParams = [];
            if (preg_match_all('#<input[^>]+type="hidden"[^>]*>#i', $html, $inputs)) {
                foreach ($inputs[0] as $tag) {
                    if (preg_match('#name="([^"]+)"#i', $tag, $mn) && preg_match('#value="([^"]*)"#i', $tag, $mv)) {
                        $queryParams[$mn[1]] = html_entity_decode($mv[1], ENT_QUOTES, 'UTF-8');
                    }
                }
            }
            if (!empty($queryParams)) {
                $confirmUrl .= (strpos($confirmUrl, '?') === false ? '?' : '&') . http_build_query($queryParams);
            }
            $res2 = httpDownloadToFile($confirmUrl, $tmpFile, 120);
            if ($res2['http_code'] >= 400) {
                @unlink($tmpFile);
                throw new RuntimeException("Tải file xác nhận Google Drive thất bại (HTTP {$res2['http_code']}).");
            }
        }
    }

    return classifyDownloadedFile($tmpFile, $url);
}

/**
 * Tải toàn bộ thư mục Google Drive công khai (thuần PHP, KHÔNG bắt buộc gdown)
 */
function downloadSource(string $url, string $destDir): string
{
    $folderId = extractGoogleDriveFolderId($url);
    if ($folderId !== null) {
        $embedUrl = 'https://drive.google.com/embeddedfolderview?id=' . urlencode($folderId) . '#list';
        $embedTmp = $destDir . DIRECTORY_SEPARATOR . 'folder_' . $folderId . '.html';
        $res = httpDownloadToFile($embedUrl, $embedTmp, 30);
        $html = (string)@file_get_contents($embedTmp);
        @unlink($embedTmp);

        if (strpos($res['final_url'], 'accounts.google.com') !== false || stripos($html, 'ServiceLogin') !== false) {
            throw new RuntimeException("Thư mục Google Drive (#{$folderId}) chưa bật chia sẻ công khai (\"Bất kỳ ai có đường liên kết\").");
        }

        $fileIds = [];
        if (preg_match_all('#drive\.google\.com/file/d/([a-zA-Z0-9_-]+)#i', $html, $matches)) {
            foreach ($matches[1] as $fid) {
                $fileIds[$fid] = true;
            }
        }

        if (!empty($fileIds)) {
            $idx = 0;
            foreach (array_keys($fileIds) as $fid) {
                $idx++;
                $fileUrl = 'https://drive.google.com/file/d/' . $fid . '/view';
                try {
                    $downloadedPath = downloadSingleRemoteFile($fileUrl, $destDir, sprintf('item_%03d_', $idx));
                    if (strtolower(pathinfo($downloadedPath, PATHINFO_EXTENSION)) === 'zip') {
                        extractZipArchive($downloadedPath, $destDir . DIRECTORY_SEPARATOR . 'unzipped_' . $idx);
                        @unlink($downloadedPath);
                    }
                } catch (Throwable $ex) {
                    // Bỏ qua file không phải ảnh/ZIP hợp lệ trong thư mục
                }
            }
            return $destDir;
        }

        // Fallback dùng gdown nếu có cài sẵn trên máy
        $whichCmd = DIRECTORY_SEPARATOR === '\\' ? 'where gdown 2>NUL' : 'which gdown 2>/dev/null';
        $gdown = trim((string)shell_exec($whichCmd));
        if ($gdown !== '') {
            $cmd = escapeshellcmd($gdown) . ' --folder ' . escapeshellarg("https://drive.google.com/drive/folders/{$folderId}") . ' -O ' . escapeshellarg($destDir) . ' 2>&1';
            shell_exec($cmd);
            return $destDir;
        }

        throw new RuntimeException("Không tìm thấy tệp nào trong thư mục Google Drive (#{$folderId}) hoặc thư mục chưa bật chia sẻ công khai.");
    }

    return downloadSingleRemoteFile($url, $destDir);
}

/**
 * Giải nén tệp ZIP an toàn (ZipArchive thuần PHP, tương thích Windows/macOS)
 */
function extractZipArchive(string $zipPath, string $extractDir): void
{
    @mkdir($extractDir, 0777, true);
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) === true) {
            $zip->extractTo($extractDir);
            $zip->close();
            return;
        }
    }
    if (DIRECTORY_SEPARATOR !== '\\') {
        shell_exec('unzip -q ' . escapeshellarg($zipPath) . ' -d ' . escapeshellarg($extractDir));
        return;
    }
    throw new RuntimeException("Không thể giải nén tệp ZIP (thiếu PHP ZipArchive): {$zipPath}");
}

/**
 * Quét đệ quy toàn bộ file ảnh trong thư mục tạm
 */
function scanImagesRecursive(string $dir): array
{
    $files = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $filename = $fileInfo->getFilename();
        if (strpos($filename, '._') === 0 || $filename === '.DS_Store' || strpos($fileInfo->getPathname(), '__MACOSX') !== false) {
            continue;
        }
        $ext = strtolower($fileInfo->getExtension());
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'heic', 'heif'], true)) {
            $files[] = $fileInfo->getPathname();
        }
    }
    natsort($files);
    return array_values($files);
}

/**
 * Chuyển đổi 1 file ảnh sang chuẩn WebP tối ưu ngay trên Client (tương thích macOS/Windows)
 */
function convertToWebp(string $inputPath, string $outputPath, int $maxWidth = 1920, int $quality = 82): bool
{
    $ext = strtolower(pathinfo($inputPath, PATHINFO_EXTENSION));
    $workingInput = $inputPath;
    $tmpJpg = null;

    // Hỗ trợ ảnh HEIC/HEIF từ iPhone trên macOS
    if (in_array($ext, ['heic', 'heif'], true) && PHP_OS === 'Darwin') {
        $tmpJpg = $outputPath . '.tmp.jpg';
        shell_exec('sips -s format jpeg ' . escapeshellarg($inputPath) . ' --out ' . escapeshellarg($tmpJpg) . ' >/dev/null 2>&1');
        if (file_exists($tmpJpg) && filesize($tmpJpg) > 0) {
            $workingInput = $tmpJpg;
        }
    }

    $info = @getimagesize($workingInput);
    if ($ext === 'webp' && $info && isset($info[0]) && $info[0] <= $maxWidth && filesize($workingInput) <= 5 * 1024 * 1024) {
        if (@copy($workingInput, $outputPath)) {
            if ($tmpJpg && file_exists($tmpJpg)) {
                @unlink($tmpJpg);
            }
            return true;
        }
    }

    // Ưu tiên 1: cwebp nếu có sẵn
    $whichCmd = DIRECTORY_SEPARATOR === '\\' ? 'where cwebp 2>NUL' : 'which cwebp 2>/dev/null';
    $cwebpLine = trim((string)shell_exec($whichCmd));
    $cwebp = $cwebpLine !== '' ? trim((string)strtok($cwebpLine, "\r\n")) : '';
    if ($cwebp !== '' && file_exists($cwebp)) {
        $resizeArg = '';
        if ($info && isset($info[0]) && $info[0] > $maxWidth) {
            $resizeArg = "-resize {$maxWidth} 0 ";
        }
        $cmd = escapeshellcmd($cwebp) . " -quiet -q {$quality} {$resizeArg}" . escapeshellarg($workingInput) . " -o " . escapeshellarg($outputPath) . " 2>/dev/null";
        shell_exec($cmd);
        if (file_exists($outputPath) && filesize($outputPath) > 0 && filesize($outputPath) <= 5 * 1024 * 1024) {
            if ($tmpJpg && file_exists($tmpJpg)) {
                @unlink($tmpJpg);
            }
            return true;
        }
    }

    // Ưu tiên 2: PHP GD (imagecreatetruecolor + imagecopyresampled chính xác trên mọi PHP 7.3+)
    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $raw = @file_get_contents($workingInput);
        $srcImg = $raw !== false ? @imagecreatefromstring($raw) : false;
        unset($raw);

        if ($srcImg) {
            $w = imagesx($srcImg);
            $h = imagesy($srcImg);
            if ($w > $maxWidth && $h > 0) {
                $newH = max(1, (int)round($h * ($maxWidth / $w)));
                $resized = imagecreatetruecolor($maxWidth, $newH);
                if ($resized) {
                    imagealphablending($resized, false);
                    imagesavealpha($resized, true);
                    if (imagecopyresampled($resized, $srcImg, 0, 0, 0, 0, $maxWidth, $newH, $w, $h)) {
                        imagedestroy($srcImg);
                        $srcImg = $resized;
                    } else {
                        imagedestroy($resized);
                    }
                }
            }

            if (function_exists('imagepalettetotruecolor')) {
                @imagepalettetotruecolor($srcImg);
            }
            @imagealphablending($srcImg, true);
            @imagesavealpha($srcImg, true);

            $ok = false;
            foreach ([$quality, 75, 65] as $qTry) {
                $ok = @imagewebp($srcImg, $outputPath, $qTry);
                if ($ok && file_exists($outputPath) && filesize($outputPath) > 0 && filesize($outputPath) <= 5 * 1024 * 1024) {
                    break;
                }
            }
            imagedestroy($srcImg);
            if ($tmpJpg && file_exists($tmpJpg)) {
                @unlink($tmpJpg);
            }
            if ($ok && file_exists($outputPath) && filesize($outputPath) > 0) {
                return true;
            }
        }
    }

    if ($tmpJpg && file_exists($tmpJpg)) {
        @unlink($tmpJpg);
    }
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
        $extractDir = $workDir . DIRECTORY_SEPARATOR . 'extracted';
        extractZipArchive($localSource, $extractDir);
        $rawImages = scanImagesRecursive($extractDir);
    } else {
        $rawImages = [$localSource];
    }

    if (empty($rawImages)) {
        throw new RuntimeException("Không tìm thấy file hình ảnh hợp lệ nào trong nguồn cung cấp.");
    }

    $totalInput = count($rawImages);
    $sliceImages = $limit > 0
        ? array_slice($rawImages, $offset, $limit)
        : array_slice($rawImages, $offset);

    if (empty($sliceImages)) {
        throw new RuntimeException("Không còn ảnh nào từ vị trí offset={$offset} (tổng cộng {$totalInput} ảnh).");
    }

    // 2. Chuyển đổi toàn bộ sang WebP ngay trên Client
    $webpFiles = [];
    $mcpPayload = [];
    $totalSizeKb = 0;

    foreach ($sliceImages as $idx => $imgPath) {
        $seq = $offset + $idx + 1;
        $outName = sprintf('photo_%02d_%s.webp', $seq, substr(md5($imgPath . microtime()), 0, 6));
        $outPath = $outDir . DIRECTORY_SEPARATOR . $outName;

        if (convertToWebp($imgPath, $outPath, $maxWidth, $quality)) {
            $webpFiles[] = $outPath;
            $sizeKb = round(filesize($outPath) / 1024, 1);
            $totalSizeKb += $sizeKb;

            if ($includeBase64) {
                $rawBytes = file_get_contents($outPath);
                $mcpPayload[] = [
                    'filename' => $outName,
                    'data'     => 'data:image/webp;base64,' . base64_encode($rawBytes),
                ];
            } else {
                $mcpPayload[] = $outPath;
            }
        }
    }

    removeDirectoryRecursive($workDir);

    if (empty($webpFiles)) {
        throw new RuntimeException("Quá trình chuyển đổi WebP thất bại cho tất cả ảnh.");
    }

    // 3. Ghi sẵn các tệp batch JSON (mặc định 10 ảnh/đợt) để AI dễ gửi tuần tự lên ohdidi_hosting_upload_images
    $batchFiles = [];
    if ($includeBase64) {
        $chunks = array_chunk($mcpPayload, $batchSize);
        $totalBatches = count($chunks);
        foreach ($chunks as $bIdx => $chunkItems) {
            $batchNum = $bIdx + 1;
            $batchPath = $outDir . DIRECTORY_SEPARATOR . sprintf('batch_%02d.json', $batchNum);
            $batchObj = [
                'batch'         => $batchNum,
                'total_batches' => $totalBatches,
                'append'        => ($offset > 0 || $batchNum > 1),
                'count'         => count($chunkItems),
                'images'        => $chunkItems,
            ];
            file_put_contents($batchPath, json_encode($batchObj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            $batchFiles[] = $batchPath;
        }
    }

    $output = [
        'success'       => true,
        'total_input'   => $totalInput,
        'offset'        => $offset,
        'total_webp'    => count($webpFiles),
        'total_size_kb' => round($totalSizeKb, 1),
        'output_dir'    => $outDir,
        'batch_size'    => $batchSize,
        'batch_files'   => $batchFiles,
        'webp_files'    => $webpFiles,
        'mcp_images'    => $mcpPayload,
    ];

    echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
} catch (Throwable $e) {
    removeDirectoryRecursive($workDir);
    echo json_encode([
        'success' => false,
        'error'   => $e->getMessage(),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
    exit(1);
}
