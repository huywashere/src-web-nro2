<?php
include '../../Controllers/Header.php';
?>

    
        
            <div class="card">
                <div class="card-body">
                    <div class="row">

                    <div class="row">
    <!-- iOS Download -->
    <div class="col-md-4 mt-1">
        <div class="card download-bg suggestion text-center">
            <div class="card-body">
                <h5 class="card-title">iOS (IPA)</h5>
                <p class="card-text">Tải bản IPA chưa ký. Cần ký ứng dụng trước khi cài trên iPhone; TestFlight đang được chuẩn bị.</p>
                <a href="/download/NgocRong2.ipa" class="btn btn-danger mt-1">Tải IPA</a>
            </div>
        </div>
    </div>
    <!-- iOS Download -->
    <div class="col-md-4 mt-1">
        <div class="card download-bg suggestion text-center">
            <div class="card-body">
                <h5 class="card-title">Windows</h5>
                <p class="card-text">Tải một tệp launcher. Mở tệp để vào game; launcher tự kiểm tra và chỉ tải những tệp có bản cập nhật.</p>
                <a href="/download/NRO2-Launcher.exe" class="btn btn-danger mt-1" download="NRO2-Launcher.exe">Tải Launcher PC</a>
            </div>
        </div>
    </div>
    <!-- iOS Download -->
    <div class="col-md-4 mt-1">
        <div class="card download-bg suggestion text-center">
            <div class="card-body">
                <h5 class="card-title">Android</h5>
                <p class="card-text">Bản Android 0.0.6, có thể cài đè bản 0.0.5.</p>
                <a href="/download/NRO2-Android-0.0.6.apk" class="btn btn-danger mt-1" download="NRO2-Android-0.0.6.apk">Tải APK</a>
            </div>
        </div>
    </div>
   
<div class="modal fade" id="java" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body">
                <div class="my-2">
                    <a href="<?= $_JavaX1 ?>"
                        class="btn btn-menu btn-danger w-100 fw-semibold my-1">JAVA X1</a>
                    <a href="<?= $_JavaX3 ?>"
                        class="btn btn-menu btn-danger w-100 fw-semibold my-1">JAVA X3</a>
                    <a href="<?= $_JavaX5 ?>"
                        class="btn btn-menu btn-danger w-100 fw-semibold my-1">JAVA X5</a>
                    <a href="<?= $_JavaX10 ?>"
                        class="btn btn-menu btn-danger w-100 fw-semibold my-1">JAVA X10</a>
                    <a href="<?= $_JavaX20 ?>"
                        class="btn btn-menu btn-danger w-100 fw-semibold my-1">JAVA X20</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    $(document).ready(function () {

        $('[data-bs-toggle="modal"]').click(function (e) {
            e.preventDefault(); // Ngăn chặn liên kết mở trang web khác

            var targetModal = $(this).attr('data-bs-target');

            $(targetModal).modal('show');
        });

        $('.modal .btn-close').click(function () {

            $(this).closest('.modal').modal('hide');
        });
    });
</script>
<?php
include '../../Controllers/Footer.php';
?>
