<?php
// Popup vòng quay ở checkout, thay popup lật thẻ (cùng tên hàm openMinigameModal nên nút ở checkout giữ nguyên).
?>
<dialog id="minigameModal" class="wheel-dialog" tabindex="-1">
    <?php require __DIR__ . '/wheel.php'; ?>
</dialog>
<script>
    window.openMinigameModal = function() {
        const dialog = document.getElementById('minigameModal');
        dialog.showModal();
        // Không để trình duyệt tự đóng khung quanh nút ✕ khi vừa mở.
        dialog.focus();
    };
    window.closeMinigameModal = function() {
        document.getElementById('minigameModal').close();
    };
    // Đã quay thì tải lại trang khi đóng, để hóa đơn tính lại quà vừa trúng.
    document.getElementById('minigameModal').addEventListener('close', function() {
        if (this.querySelector('[data-wheel]').dataset.played === '1') {
            location.reload();
        }
    });
</script>
