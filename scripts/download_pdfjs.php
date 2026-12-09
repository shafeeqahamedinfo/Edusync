<?php
$url = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
$ctx = stream_context_create([
    'http' => ['timeout' => 5],
    'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false]
]);
$data = @file_get_contents($url, false, $ctx);
if ($data !== false && strlen($data) > 1000) {
    if (!is_dir(__DIR__ . '/../assets/js/vendor')) {
        mkdir(__DIR__ . '/../assets/js/vendor', 0777, true);
    }
    file_put_contents(__DIR__ . '/../assets/js/vendor/pdf.min.js', $data);
    echo "Saved pdf.min.js (" . strlen($data) . " bytes)\n";
    
    $workerUrl = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    $workerData = @file_get_contents($workerUrl, false, $ctx);
    if ($workerData !== false && strlen($workerData) > 1000) {
        file_put_contents(__DIR__ . '/../assets/js/vendor/pdf.worker.min.js', $workerData);
        echo "Saved pdf.worker.min.js (" . strlen($workerData) . " bytes)\n";
    }
} else {
    echo "Could not download directly (will use CDN in browser)\n";
}
