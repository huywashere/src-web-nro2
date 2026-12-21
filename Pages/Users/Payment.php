<?php
include '../../Controllers/Header.php';
require_once '../../Controllers/ApiPay.php';
if (empty($_SESSION['payment_csrf'])) {
    $_SESSION['payment_csrf'] = bin2hex(random_bytes(32));
}
$apipay = apipayConfig();
$paymentReady = $apipay['accessKey'] !== '' && $apipay['secretKey'] !== ''
    && $apipay['webhookSecret'] !== '' && $apipay['bankPublicId'] !== '';
$canCreatePayment = $_Login !== null && $paymentReady;
?>
<div class="card">
    <div class="card-body">
        <h4>Nạp tiền qua ngân hàng</h4>
        <p>Chọn số tiền để tạo mã QR chuyển khoản. Tiền được cộng vào tài khoản theo tỉ lệ x1 sau khi ngân hàng xác nhận.</p>
        <?php if ($_Login === null): ?>
            <div class="alert alert-info">Bạn cần <a href="/Auth/Login?next=payment">đăng nhập</a> để nạp tiền.</div>
        <?php elseif (!$paymentReady): ?>
            <div class="alert alert-warning">Nạp tiền đang được cấu hình. Chưa thể tạo mã QR lúc này.</div>
        <?php endif; ?>
            <form id="apipay-form">
                <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['payment_csrf'], ENT_QUOTES, 'UTF-8') ?>">
                <label for="apipay-amount" class="form-label">Chọn số tiền</label>
                <select id="apipay-amount" name="amount" class="form-select mb-3" required>
                    <option value="10000">10.000 đ</option>
                    <option value="20000">20.000 đ</option>
                    <option value="50000">50.000 đ</option>
                    <option value="100000">100.000 đ</option>
                    <option value="200000">200.000 đ</option>
                    <option value="500000">500.000 đ</option>
                    <option value="1000000">1.000.000 đ</option>
                    <option value="2000000">2.000.000 đ</option>
                </select>
                <button type="submit" class="btn btn-primary" <?= $canCreatePayment ? '' : 'disabled' ?>>Tạo mã QR thanh toán</button>
            </form>
            <p id="apipay-message" class="mt-3" role="status"></p>
        <?php if ($_Login !== null): ?>
            <div class="mt-4" aria-live="polite">
                <h5>Trạng thái nạp tiền</h5>
                <p id="apipay-balance">Đang kiểm tra số dư...</p>
                <div id="apipay-orders"></div>
            </div>
            <script>
            (function () {
                const balance = document.getElementById('apipay-balance');
                const orders = document.getElementById('apipay-orders');
                const format = value => new Intl.NumberFormat('vi-VN').format(value);
                async function refreshPaymentStatus() {
                    if (document.hidden) return;
                    try {
                        const response = await fetch('/Api/Bank/PaymentStatus.php', {
                            credentials: 'same-origin', cache: 'no-store'
                        });
                        const data = await response.json();
                        if (!response.ok) throw new Error(data.error || 'Không tải được trạng thái.');
                        balance.textContent = 'Số dư: ' + format(data.coin) + ' Coin · Tổng nạp: '
                            + format(data.totalTopup) + ' Coin';
                        orders.replaceChildren();
                        if (!data.orders.length) {
                            orders.textContent = 'Bạn chưa có đơn nạp qua ngân hàng.';
                            return;
                        }
                        for (const order of data.orders) {
                            const row = document.createElement('p');
                            const status = order.status === 'COMPLETED' ? 'Đã cộng Coin'
                                : order.status === 'PENDING' ? 'Đang chờ thanh toán' : 'Không thành công';
                            row.textContent = 'Đơn #' + order.id + ' · ' + format(order.amount)
                                + ' đ · ' + status;
                            if (order.status === 'PENDING' && order.payUrl) {
                                const url = new URL(order.payUrl);
                                if (url.protocol === 'https:' && url.hostname === 'pay.apipay.vn') {
                                    const link = document.createElement('a');
                                    link.href = url.href;
                                    link.textContent = ' Tiếp tục thanh toán';
                                    link.className = 'ms-2';
                                    row.appendChild(link);
                                }
                            }
                            orders.appendChild(row);
                        }
                    } catch (error) {
                        balance.textContent = error.message;
                    }
                }
                refreshPaymentStatus();
                setInterval(refreshPaymentStatus, 8000);
                document.addEventListener('visibilitychange', refreshPaymentStatus);
            })();
            </script>
        <?php endif; ?>
        <?php if ($canCreatePayment): ?>
            <script>
            document.getElementById('apipay-form').addEventListener('submit', async function (event) {
                event.preventDefault();
                const button = this.querySelector('button');
                const message = document.getElementById('apipay-message');
                button.disabled = true;
                message.textContent = 'Đang tạo yêu cầu thanh toán...';
                try {
                    const response = await fetch('/Api/Bank/CreatePayment.php', {
                        method: 'POST',
                        body: new FormData(this),
                        credentials: 'same-origin'
                    });
                    const data = await response.json();
                    if (!response.ok || !data.payUrl) throw new Error(data.error || 'Không tạo được mã QR.');
                    const url = new URL(data.payUrl);
                    if (url.protocol !== 'https:' || url.hostname !== 'pay.apipay.vn') throw new Error('Liên kết thanh toán không hợp lệ.');
                    window.location.assign(url.href);
                } catch (error) {
                    message.textContent = error.message;
                    button.disabled = false;
                }
            });
            </script>
        <?php endif; ?>
    </div>
</div>
<?php include '../../Controllers/Footer.php'; ?>
