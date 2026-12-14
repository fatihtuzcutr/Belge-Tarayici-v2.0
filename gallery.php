<?php
// JSON API Mode
if (isset($_GET['action'])) {
    header("Access-Control-Allow-Origin: *");
    header("Content-Type: application/json");
    header("Cache-Control: no-store");

    $room = isset($_REQUEST['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room']) : 'default';
    if (empty($room)) $room = 'default';
    $dir = __DIR__ . "/uploads/" . $room . "/";

    if ($_GET['action'] === 'list') {
        $files = [];
        if (is_dir($dir) && ($dh = opendir($dir))) {
            while (($file = readdir($dh)) !== false) {
                if ($file === '.' || $file === '..' || $file === 'latest.json' || $file === 'drawings.txt') continue;
                $filePath = $dir . $file;
                if (is_file($filePath)) {
                    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'])) {
                        $files[] = [
                            'name' => $file,
                            'url' => 'uploads/' . $room . '/' . $file,
                            'type' => $ext === 'pdf' ? 'pdf' : 'image',
                            'date' => filemtime($filePath),
                        ];
                    }
                }
            }
            closedir($dh);
        }
        usort($files, function ($a, $b) { return $b['date'] - $a['date']; });

        // Current projection
        $current = null;
        $latestFile = $dir . "latest.json";
        if (file_exists($latestFile)) {
            $latestData = json_decode(file_get_contents($latestFile), true);
            if ($latestData && isset($latestData['url'])) {
                $current = $latestData['url'];
            }
        }

        echo json_encode(['success' => true, 'files' => $files, 'current' => $current]);
        exit;
    }

    if ($_GET['action'] === 'project' && isset($_REQUEST['file'])) {
        $fileToProject = basename($_REQUEST['file']);
        $fullPath = $dir . $fileToProject;
        if (file_exists($fullPath)) {
            touch($fullPath);
            $stateData = json_encode([
                'success' => true,
                'url' => 'uploads/' . $room . '/' . $fileToProject,
                'timestamp' => time()
            ]);
            file_put_contents($dir . "latest.json", $stateData);
            $drawFile = $dir . "drawings.txt";
            if (file_exists($drawFile)) @file_put_contents($drawFile, "");
            echo json_encode(['success' => true, 'projected' => $fileToProject]);
        } else {
            echo json_encode(['success' => false, 'error' => 'File not found']);
        }
        exit;
    }

    echo json_encode(['success' => false, 'error' => 'Invalid action']);
    exit;
}
?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resim Galerisi</title>
    <!-- Use FontAwesome for icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/all.min.css">
    <link rel="icon" href="favicon.ico" type="image/x-icon">
    <style>
        body {
            background-color: #111827;
            color: #fff;
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 20px;
            padding-bottom: 80px;
            /* Space for bottom bar */
        }

        h1 {
            text-align: center;
            margin-bottom: 20px;
        }

        .header-actions {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            gap: 15px;
        }

        .gallery-item {
            background: #1f2937;
            padding: 5px;
            border-radius: 8px;
            overflow: hidden;
            transition: transform 0.2s;
            position: relative;
            cursor: pointer;
        }

        .gallery-item:hover {
            transform: scale(1.03);
            z-index: 10;
        }

        .gallery-item img {
            width: 100%;
            height: 150px;
            object-fit: cover;
            border-radius: 4px;
            display: block;
        }

        .gallery-item .date {
            font-size: 0.8rem;
            color: #9ca3af;
            padding: 5px;
            text-align: center;
        }

        /* Selection Checkbox */
        .select-checkbox {
            position: absolute;
            top: 10px;
            right: 10px;
            width: 24px;
            height: 24px;
            background: rgba(0, 0, 0, 0.5);
            border: 2px solid white;
            border-radius: 50%;
            display: none;
            /* Hidden by default */
            justify-content: center;
            align-items: center;
            color: white;
            pointer-events: none;
            /* Let parent handle click */
        }

        .gallery-item.selected {
            border: 2px solid #3b82f6;
        }

        .gallery-item.selected .select-checkbox {
            background: #3b82f6;
            border-color: #3b82f6;
            display: flex;
        }

        .selecting .select-checkbox {
            display: flex;
            /* Show empty checkboxes in select mode */
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            text-decoration: none;
            font-size: 1rem;
            font-weight: 500;
            padding: 10px 20px;
            border-radius: 50px;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.35);
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }

        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.5);
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
        }

        .back-btn:active {
            transform: translateY(0);
            box-shadow: 0 2px 10px rgba(59, 130, 246, 0.35);
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1rem;
            color: white;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-action {
            background-color: #374151;
        }

        .btn-action:hover {
            background-color: #4b5563;
        }

        .btn-action.active {
            background-color: #3b82f6;
        }

        .btn-close {
            background-color: #4b5563;
        }

        .btn-delete {
            background-color: #ef4444;
        }

        .btn:hover {
            opacity: 0.9;
        }

        /* Bottom Toolbar */
        .selection-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            background: #1f2937;
            padding: 15px 20px;
            display: flex;
            justify-content: center;
            align-items: center;
            box-shadow: 0 -4px 6px rgba(0, 0, 0, 0.3);
            transform: translateY(100%);
            transition: transform 0.3s;
            z-index: 100;
        }

        .selection-bar.show {
            transform: translateY(0);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 100;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.9);
            justify-content: center;
            align-items: center;
            flex-direction: column;
        }

        .modal img {
            max-width: 90%;
            max-height: 80vh;
            border: 2px solid #fff;
            border-radius: 4px;
        }

        .modal-controls {
            margin-top: 20px;
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
            justify-content: center;
        }

        /* Protection Badge (Interactive Lock) */
        .protected-badge {
            position: absolute;
            bottom: 35px; /* Above the date text */
            right: 8px;
            width: 28px;
            height: 28px;
            background: rgba(30, 41, 59, 0.8);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            color: #9ca3af;
            font-size: 0.85rem;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.3);
            z-index: 15;
            transition: all 0.2s ease;
            cursor: pointer;
        }

        .protected-badge:hover {
            transform: scale(1.1);
            background: rgba(51, 65, 85, 0.9);
            color: white;
            border-color: rgba(255, 255, 255, 0.4);
        }

        .gallery-item.is-protected .protected-badge {
            background: #059669;
            color: white;
            border-color: transparent;
        }

        .gallery-item.is-protected .protected-badge:hover {
            background: #10b981;
        }

        .btn-protect {
            background-color: #059669;
        }

        .btn-protect:hover {
            background-color: #047857;
        }
    </style>
</head>

<body>
    <?php
    // Room Management
    $room = isset($_REQUEST['room']) ? preg_replace('/[^a-zA-Z0-9_\-]/', '', $_REQUEST['room']) : 'default';
    if (empty($room))
        $room = 'default';

    $dir = __DIR__ . "/uploads/" . $room . "/";
    if (!file_exists($dir)) {
        @mkdir($dir, 0777, true);
    }

    // --- Backend Logic ---
    
    // 1. Touch/Project Image
    if (isset($_POST['touch_file'])) {
        $fileToTouch = basename($_POST['touch_file']);
        $fullPath = $dir . $fileToTouch;

        if (file_exists($fullPath)) {
            touch($fullPath);
            $stateData = json_encode([
                'success' => true,
                'url' => 'uploads/' . $room . '/' . $fileToTouch,
                'timestamp' => time()
            ]);
            file_put_contents($dir . "latest.json", $stateData);
            $drawFile = $dir . "drawings.txt";
            if (file_exists($drawFile))
                @file_put_contents($drawFile, "");
            echo "<script>window.location.href='index.html?room=" . $room . "';</script>";
        }
    }

    // 2. Single Delete
    if (isset($_POST['delete_file'])) {
        $fileToDelete = basename($_POST['delete_file']);
        $fullPath = $dir . $fileToDelete;
        if (file_exists($fullPath)) {
            unlink($fullPath);
            echo "<script>window.location.href='gallery.php?room=" . $room . "';</script>"; // Silent reload
        }
    }

    // 3. Bulk Delete
    if (isset($_POST['bulk_delete']) && isset($_POST['files'])) {
        $filesToDelete = json_decode($_POST['files'], true);
        if (is_array($filesToDelete)) {
            foreach ($filesToDelete as $f) {
                $f = basename($f); // Security
                $p = $dir . $f;
                if (file_exists($p))
                    unlink($p);
            }
            echo "<script>window.location.href='gallery.php?room=" . $room . "';</script>";
        }
    }
    ?>

    <!-- Header Actions -->
    <div class="header-actions">
        <a href="index.html?room=<?php echo $room; ?>" class="back-btn"><i class="fas fa-arrow-left"></i> Geri Dön</a>
        <div style="display: flex; gap: 10px;">
            <button id="selectAllBtn" class="btn btn-action" onclick="selectAllImages()" style="display: none;">
                <i class="fas fa-check-double"></i> Tümünü Seç
            </button>
            <button class="btn btn-action" onclick="document.getElementById('fileUploadInput').click()"
                style="background-color: #10b981;">
                <i class="fas fa-upload"></i> Yükle
            </button>
            <input type="file" id="fileUploadInput" accept="image/*,application/pdf" multiple style="display:none;"
                onchange="handleFileUpload(this)">
            <button id="toggleSelectBtn" class="btn btn-action" onclick="toggleSelectionMode()">
                <i class="fas fa-check-square"></i> Seç
            </button>
        </div>
    </div>

    <h1>Yüklenen Dosyalar</h1>

    <!-- Image Grid -->
    <div class="gallery-grid" id="galleryGrid">
        <?php
        $files = [];
        if (is_dir($dir)) {
            if ($dh = opendir($dir)) {
                while (($file = readdir($dh)) !== false) {
                    if ($file != "." && $file != "..") {
                        $filePath = $dir . $file;
                        if (is_file($filePath)) {
                            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'pdf'])) {
                                $files[] = [
                                    'name' => $file,
                                    'date' => filemtime($filePath)
                                ];
                            }
                        }
                    }
                }
                closedir($dh);
            }
        }
        // Sort items by modification date descending
        usort($files, function ($a, $b) {
            return $b['date'] - $a['date'];
        });

        foreach ($files as $f):
            ?>
            <div class="gallery-item <?php echo strpos($f['name'], '_protected') !== false ? 'is-protected' : ''; ?>"
                data-filename="<?php echo $f['name']; ?>"
                data-protected="<?php echo strpos($f['name'], '_protected') !== false ? 'true' : 'false'; ?>"
                data-type="<?php echo pathinfo($f['name'], PATHINFO_EXTENSION) === 'pdf' ? 'pdf' : 'image'; ?>"
                onclick="handleItemClick(this, 'uploads/<?php echo $room . '/' . $f['name']; ?>', '<?php echo $f['name']; ?>')">
                <div class="select-checkbox"><i class="fas fa-check"></i></div>
                
                <div class="protected-badge" 
                     title="<?php echo strpos($f['name'], '_protected') !== false ? 'Korumayi Kaldir' : 'Silinmeye Karsi Koru'; ?>"
                     onclick="event.stopPropagation(); toggleSingleProtection('<?php echo $f['name']; ?>', this.closest('.gallery-item'))">
                    <i class="fas <?php echo strpos($f['name'], '_protected') !== false ? 'fa-lock' : 'fa-lock-open'; ?>"></i>
                </div>

                <?php if (pathinfo($f['name'], PATHINFO_EXTENSION) === 'pdf'): ?>
                    <div
                        style="height: 150px; display: flex; flex-direction: column; align-items: center; justify-content: center; background: #374151; border-radius: 4px;">
                        <i class="fas fa-file-pdf" style="font-size: 3rem; color: #ef4444;"></i>
                        <span
                            style="font-size: 0.7rem; margin-top: 10px; color: #9ca3af; text-align: center; padding: 0 5px;"><?php echo $f['name']; ?></span>
                    </div>
                <?php else: ?>
                    <img src="uploads/<?php echo $room . '/' . $f['name']; ?>" loading="lazy">
                <?php endif; ?>
                <div class="date"><?php echo date("d.m H:i", $f['date']); ?></div>
            </div>
        <?php endforeach; ?>

        <?php if (empty($files)): ?>
            <p style="grid-column: 1/-1; text-align: center; color: #6b7280;">Henüz dosya yok.</p>
        <?php endif; ?>
    </div>

    <!-- Selection Bottom Bar -->
    <div class="selection-bar" id="selectionBar">
        <div style="display:flex; gap:16px; align-items:center; justify-content:center; flex-wrap: wrap;">
            <span id="selectedCount" style="color: #9ca3af;">0 dosya seçildi</span>
            <button type="button" class="btn btn-protect" onclick="handleBulkProtect(true)">
                <i class="fas fa-lock"></i> Koru
            </button>
            <button type="button" class="btn btn-action" onclick="handleBulkProtect(false)">
                <i class="fas fa-lock-open"></i> Korumayi Kaldir
            </button>
            <button type="button" class="btn btn-delete" onclick="handleBulkDelete()">
                <i class="fas fa-trash"></i> Seçilileri Sil
            </button>
        </div>
    </div>

    <!-- Modal (Single View) -->
    <div id="imageModal" class="modal">
        <img id="modalImg" src="">
        <div class="modal-controls">
            <button class="btn btn-close" onclick="closeModal()">
                <i class="fas fa-times"></i> Kapat
            </button>

            <!-- Send to Projector Button -->
            <button type="button" class="btn btn-send" style="background-color: #3b82f6;" onclick="handleProject()">
                <i class="fas fa-desktop"></i> Yansit
            </button>
            <form method="POST" id="projectForm" style="display:none;">
                <input type="hidden" name="touch_file" id="touchInput" value="">
            </form>

            <!-- Protection Toggle -->
            <button type="button" id="modalProtectBtn" class="btn btn-protect" onclick="handleSingleProtect()">
                <i class="fas fa-lock"></i> Koru
            </button>

            <!-- Delete Button -->
            <button type="button" class="btn btn-delete" id="modalDeleteBtn" onclick="handleSingleDelete()">
                <i class="fas fa-trash"></i> Sil
            </button>
            <form method="POST" id="deleteForm" style="display:none;">
                <input type="hidden" name="delete_file" id="deleteInput" value="">
            </form>
        </div>
    </div>

    <!-- Bulk Delete Hidden Form -->
    <form method="POST" id="bulkDeleteForm" style="display:none;">
        <input type="hidden" name="bulk_delete" value="1">
        <input type="hidden" name="files" id="bulkFilesInput">
    </form>

    <!-- Custom Alert/Confirm Modal -->
    <div id="custom-modal" class="custom-modal">
        <div class="custom-modal-backdrop"></div>
        <div class="custom-modal-content">
            <div class="custom-modal-icon" id="modal-icon">
                <i class="fas fa-info-circle"></i>
            </div>
            <p class="custom-modal-message" id="modal-message">Mesaj</p>
            <div class="custom-modal-buttons">
                <button id="modal-cancel" class="modal-btn modal-btn-secondary">Iptal</button>
                <button id="modal-confirm" class="modal-btn modal-btn-primary">Tamam</button>
            </div>
        </div>
    </div>

    <style>
        /* Custom Alert/Confirm Modal */
        .custom-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 2000;
            display: flex;
            justify-content: center;
            align-items: center;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }

        .custom-modal.show {
            opacity: 1;
            visibility: visible;
        }

        .custom-modal-backdrop {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
        }

        .custom-modal-content {
            position: relative;
            background: linear-gradient(135deg, rgba(30, 30, 30, 0.95) 0%, rgba(20, 20, 20, 0.98) 100%);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid rgba(255, 255, 255, 0.15);
            border-radius: 20px;
            padding: 30px 40px;
            min-width: 320px;
            max-width: 90%;
            text-align: center;
            box-shadow: 0 25px 50px rgba(0, 0, 0, 0.5), 0 0 0 1px rgba(255, 255, 255, 0.05);
            transform: scale(0.9) translateY(20px);
            transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .custom-modal.show .custom-modal-content {
            transform: scale(1) translateY(0);
        }

        .custom-modal-icon {
            font-size: 3rem;
            margin-bottom: 20px;
            color: #3b82f6;
        }

        .custom-modal-icon.icon-success {
            color: #10b981;
        }

        .custom-modal-icon.icon-warning {
            color: #f59e0b;
        }

        .custom-modal-icon.icon-question {
            color: #8b5cf6;
        }

        .custom-modal-icon.icon-danger {
            color: #ef4444;
        }

        .custom-modal-message {
            font-size: 1.1rem;
            color: #e5e7eb;
            margin-bottom: 25px;
            line-height: 1.6;
        }

        .custom-modal-buttons {
            display: flex;
            gap: 12px;
            justify-content: center;
        }

        .modal-btn {
            padding: 12px 28px;
            border: none;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            min-width: 100px;
        }

        .modal-btn-primary {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.4);
        }

        .modal-btn-primary:hover {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            transform: translateY(-2px);
        }

        .modal-btn-danger {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.4);
        }

        .modal-btn-danger:hover {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            transform: translateY(-2px);
        }

        .modal-btn-secondary {
            background: rgba(255, 255, 255, 0.1);
            color: #9ca3af;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .modal-btn-secondary:hover {
            background: rgba(255, 255, 255, 0.15);
            color: white;
        }
    </style>

    <script>
        // Modern Modal System
        const customModal = document.getElementById('custom-modal');
        const modalMessage = document.getElementById('modal-message');
        const modalIcon = document.getElementById('modal-icon');
        const modalConfirmBtn = document.getElementById('modal-confirm');
        const modalCancelBtn = document.getElementById('modal-cancel');
        const customModalBackdrop = customModal.querySelector('.custom-modal-backdrop');

        let modalResolve = null;

        function showModal(message, type = 'alert', icon = 'info-circle', confirmStyle = 'primary', autoCloseMs = 0) {
            return new Promise((resolve) => {
                modalResolve = resolve;
                modalMessage.textContent = message;

                const iconClass = {
                    'info-circle': 'fa-info-circle',
                    'check-circle': 'fa-check-circle',
                    'exclamation-triangle': 'fa-exclamation-triangle',
                    'question-circle': 'fa-question-circle',
                    'trash': 'fa-trash-alt'
                };
                modalIcon.innerHTML = `<i class="fas ${iconClass[icon] || 'fa-info-circle'}"></i>`;

                modalIcon.className = 'custom-modal-icon';
                if (icon === 'check-circle') modalIcon.classList.add('icon-success');
                else if (icon === 'exclamation-triangle') modalIcon.classList.add('icon-warning');
                else if (icon === 'question-circle') modalIcon.classList.add('icon-question');
                else if (icon === 'trash') modalIcon.classList.add('icon-danger');

                // Set confirm button style
                modalConfirmBtn.className = 'modal-btn';
                if (confirmStyle === 'danger') {
                    modalConfirmBtn.classList.add('modal-btn-danger');
                } else {
                    modalConfirmBtn.classList.add('modal-btn-primary');
                }

                if (type === 'confirm') {
                    modalCancelBtn.style.display = 'block';
                } else {
                    modalCancelBtn.style.display = 'none';
                }

                customModal.classList.add('show');

                // Auto close if requested
                if (autoCloseMs > 0) {
                    setTimeout(() => {
                        if (customModal.classList.contains('show')) {
                            closeCustomModal(true);
                        }
                    }, autoCloseMs);
                }
            });
        }

        function closeCustomModal(result) {
            customModal.classList.remove('show');
            if (modalResolve) {
                modalResolve(result);
                modalResolve = null;
            }
        }

        modalConfirmBtn.addEventListener('click', () => closeCustomModal(true));
        modalCancelBtn.addEventListener('click', () => closeCustomModal(false));
        customModalBackdrop.addEventListener('click', () => closeCustomModal(false));

        window.showAlert = (message, icon = 'info-circle') => showModal(message, 'alert', icon);
        window.showConfirm = (message, icon = 'question-circle', confirmStyle = 'primary') => showModal(message, 'confirm', icon, confirmStyle);
        window.showSuccess = (message) => showModal(message, 'alert', 'check-circle', 'primary', 2000);
        window.showWarning = (message) => showModal(message, 'alert', 'exclamation-triangle');
    </script>

    <script>
        let isSelectionMode = false;
        let selectedFiles = new Set();
        let currentFilename = '';

        const galleryGrid = document.getElementById('galleryGrid');
        const selectionBar = document.getElementById('selectionBar');
        const selectedCountSpan = document.getElementById('selectedCount');
        const bulkFilesInput = document.getElementById('bulkFilesInput');
        const toggleSelectBtn = document.getElementById('toggleSelectBtn');
        const selectAllBtn = document.getElementById('selectAllBtn');
        const modal = document.getElementById('imageModal');
        const modalImg = document.getElementById('modalImg');
        const deleteInput = document.getElementById('deleteInput');
        const touchInput = document.getElementById('touchInput');

        function toggleSelectionMode() {
            isSelectionMode = !isSelectionMode;

            if (isSelectionMode) {
                galleryGrid.classList.add('selecting');
                toggleSelectBtn.classList.add('active');
                toggleSelectBtn.innerHTML = '<i class="fas fa-times"></i> Iptal';
                selectAllBtn.style.display = 'flex';
                selectionBar.classList.add('show');
            } else {
                galleryGrid.classList.remove('selecting');
                toggleSelectBtn.classList.remove('active');
                toggleSelectBtn.innerHTML = '<i class="fas fa-check-square"></i> Seç';
                selectAllBtn.style.display = 'none';
                selectionBar.classList.remove('show');
                selectedFiles.clear();
                updateSelectionUI();
            }
        }

        function selectAllImages() {
            const allItems = document.querySelectorAll('.gallery-item[data-filename]');

            // Eger tüm resimler seçiliyse, hepsini kaldir
            if (selectedFiles.size === allItems.length) {
                selectedFiles.clear();
                allItems.forEach(item => {
                    item.classList.remove('selected');
                });
                selectAllBtn.innerHTML = '<i class="fas fa-check-double"></i> Tümünü Seç';
            } else {
                // Tüm resimleri seç
                allItems.forEach(item => {
                    const filename = item.getAttribute('data-filename');
                    selectedFiles.add(filename);
                    item.classList.add('selected');
                });
                selectAllBtn.innerHTML = '<i class="fas fa-times-circle"></i> Seçimi Temizle';
            }

            updateSelectionUI();
        }

        let lastClickTime = 0;
        function handleItemClick(element, src, filename) {
            const currentTime = new Date().getTime();
            const clickDiff = currentTime - lastClickTime;
            lastClickTime = currentTime;

            if (isSelectionMode) {
                if (selectedFiles.has(filename)) {
                    selectedFiles.delete(filename);
                    element.classList.remove('selected');
                } else {
                    selectedFiles.add(filename);
                    element.classList.add('selected');
                }
                updateSelectionUI();
            } else {
                if (clickDiff < 300) { // Double click
                    openModal(src, filename);
                } else {
                    // Single click to project
                    setTimeout(() => {
                        if (new Date().getTime() - lastClickTime >= 300) {
                            touchInput.value = filename;
                            document.getElementById('projectForm').submit();
                        }
                    }, 300);
                }
            }
        }

        function updateSelectionUI() {
            selectedCountSpan.textContent = selectedFiles.size + ' dosya seçildi';
            bulkFilesInput.value = JSON.stringify(Array.from(selectedFiles));

            // "Tümünü Seç" butonunun metnini güncelle
            const allItems = document.querySelectorAll('.gallery-item[data-filename]');
            if (selectedFiles.size === allItems.length && allItems.length > 0) {
                selectAllBtn.innerHTML = '<i class="fas fa-times-circle"></i> Seçimi Temizle';
            } else {
                selectAllBtn.innerHTML = '<i class="fas fa-check-double"></i> Tümünü Seç';
            }
        }

        function openModal(src, filename) {
            const item = document.querySelector(`.gallery-item[data-filename="${filename}"]`);
            const isProtected = item && item.getAttribute('data-protected') === 'true';

            modal.style.display = 'flex';
            modalImg.src = src;
            currentFilename = filename;
            deleteInput.value = filename;
            touchInput.value = filename;

            // Update protect button label
            const protectBtn = document.getElementById('modalProtectBtn');
            if (protectBtn) {
                if (isProtected) {
                    protectBtn.innerHTML = '<i class="fas fa-lock-open"></i> Korumayi Kaldir';
                    protectBtn.style.backgroundColor = '#fbbf24'; // Amber
                } else {
                    protectBtn.innerHTML = '<i class="fas fa-lock"></i> Koru';
                    protectBtn.style.backgroundColor = '#059669'; // Green
                }
            }
        }

        function closeModal() {
            modal.style.display = 'none';
        }

        // Project image handler
        async function handleProject() {
            const confirmed = await showConfirm('Bu dosyayi tahtaya yansitmak istiyor musunuz?', 'question-circle', 'primary');
            if (confirmed) {
                document.getElementById('projectForm').submit();
            }
        }

        // Single delete handler
        async function handleSingleDelete() {
            const confirmed = await showConfirm('Bu dosyayi silmek istediginize emin misiniz?', 'trash', 'danger');
            if (confirmed) {
                document.getElementById('deleteForm').submit();
            }
        }

        // Bulk delete handler
        async function handleBulkDelete() {
            if (selectedFiles.size === 0) {
                await showAlert('Lütfen silmek için dosya seçin.', 'exclamation-triangle');
                return;
            }
            const confirmed = await showConfirm(`${selectedFiles.size} dosyayi silmek istediginize emin misiniz?`, 'trash', 'danger');
            if (confirmed) {
                document.getElementById('bulkDeleteForm').submit();
            }
        }

        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal();
        });

        // Protection Handlers
        async function handleBulkProtect(protect = true) {
            if (selectedFiles.size === 0) {
                await showAlert('Lütfen islem yapmak için dosya seçin.', 'exclamation-triangle');
                return;
            }

            const action = protect ? 'protect' : 'unprotect';
            const msg = protect ? `${selectedFiles.size} dosyayi korumaya almak istiyor musunuz?` : `${selectedFiles.size} dosyanin korumasini kaldirmak istiyor musunuz?`;

            const confirmed = await showConfirm(msg, 'lock', 'primary');
            if (confirmed) {
                try {
                    const res = await fetch('api/protect.php?room=<?php echo $room; ?>', {
                        method: 'POST',
                        body: JSON.stringify({
                            files: Array.from(selectedFiles),
                            action: action
                        })
                    });
                    const data = await res.json();
                    if (data.success) {
                        await showSuccess('Islem basarili.');
                        window.location.reload();
                    } else {
                        await showWarning('Hata: ' + data.error);
                    }
                } catch (err) {
                    console.error(err);
                    await showWarning('Sunucuyla iletisim kurulamadi.');
                }
            }
        }

        async function handleSingleProtect() {
            const item = document.querySelector(`.gallery-item[data-filename="${currentFilename}"]`);
            const isProtected = item && item.getAttribute('data-protected') === 'true';
            const action = isProtected ? 'unprotect' : 'protect';
            const msg = isProtected ? 'Bu dosyanin korumasini kaldirmak istiyor musunuz?' : 'Bu dosyayi otomatik silinmeye karsi korumak istiyor musunuz?';

            const confirmed = await showConfirm(msg, 'lock', 'primary');
            if (confirmed) {
                const success = await toggleSingleProtection(currentFilename, item);
                if (success) {
                    // Update modal protect button if modal is open
                    const protectBtn = document.getElementById('modalProtectBtn');
                    if (protectBtn) {
                        const nowProtected = item.getAttribute('data-protected') === 'true';
                        if (nowProtected) {
                            protectBtn.innerHTML = '<i class="fas fa-lock-open"></i> Korumayi Kaldir';
                            protectBtn.style.backgroundColor = '#fbbf24';
                        } else {
                            protectBtn.innerHTML = '<i class="fas fa-lock"></i> Koru';
                            protectBtn.style.backgroundColor = '#059669';
                        }
                    }
                }
            }
        }

        async function toggleSingleProtection(filename, itemElement) {
            const isProtected = itemElement.getAttribute('data-protected') === 'true';
            const action = isProtected ? 'unprotect' : 'protect';

            try {
                const res = await fetch('api/protect.php?room=<?php echo $room; ?>', {
                    method: 'POST',
                    body: JSON.stringify({
                        files: [filename],
                        action: action
                    })
                });
                const data = await res.json();
                if (data.success) {
                    await showSuccess('Islem basarili.');
                    
                    // Update the element state without full reload
                    const newProtected = !isProtected;
                    const newFilename = data.new_filenames ? data.new_filenames[0] : (newProtected ? filename.replace(/\.([^.]+)$/, '_protected.$1') : filename.replace('_protected.', '.'));
                    
                    itemElement.setAttribute('data-protected', newProtected ? 'true' : 'false');
                    itemElement.setAttribute('data-filename', newFilename);
                    itemElement.classList.toggle('is-protected', newProtected);
                    
                    const badge = itemElement.querySelector('.protected-badge');
                    if (badge) {
                        badge.title = newProtected ? 'Korumayi Kaldir' : 'Silinmeye Karsi Koru';
                        badge.innerHTML = `<i class="fas ${newProtected ? 'fa-lock' : 'fa-lock-open'}"></i>`;
                    }
                    
                    // Update global state if this was the current modal file
                    if (currentFilename === filename) {
                        currentFilename = newFilename;
                    }
                    
                    return true;
                } else {
                    await showWarning('Hata: ' + data.error);
                }
            } catch (err) {
                console.error(err);
                await showWarning('Sunucuyla iletisim kurulamadi.');
            }
            return false;
        }

        async function handleFileUpload(input) {
            if (!input.files || input.files.length === 0) return;

            const files = Array.from(input.files);
            let successCount = 0;
            let errorCount = 0;
            let lastError = "";

            for (const file of files) {
                const formData = new FormData();
                formData.append('image', file);

                try {
                    const res = await fetch('api/upload.php?room=<?php echo $room; ?>', {
                        method: 'POST',
                        body: formData
                    });
                    const data = await res.json();

                    if (data.success) {
                        successCount++;
                    } else {
                        errorCount++;
                        lastError = data.error;
                    }
                } catch (err) {
                    console.error('Upload error:', err);
                    errorCount++;
                    lastError = "Baglanti hatasi";
                }
            }

            if (successCount > 0 && errorCount === 0) {
                await showSuccess(`${successCount} dosya basariyla yüklendi!`);
                window.location.reload();
            } else if (successCount > 0 && errorCount > 0) {
                await showWarning(`${successCount} dosya yüklendi, ${errorCount} dosya yüklenemedi.\nSon hata: ${lastError}`);
                window.location.reload();
            } else {
                await showWarning('Yükleme hatasi: ' + lastError);
            }

            input.value = ''; // Reset input
        }
    </script>
</body>

</html>


