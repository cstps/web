(function () {
    'use strict';

    // 등록 키는 브라우저 안에서만 QR 코드로 그린다. 다른 서버로 보내지 않는다.
    var box = document.querySelector('.staff-otp-qr');
    if (!box || typeof window.qrcode !== 'function') {
        document.querySelector('.staff-otp details').open = true;
        return;
    }

    var qr = window.qrcode(0, 'M');
    qr.addData(box.getAttribute('data-otp'));
    qr.make();

    var count = qr.getModuleCount();
    var margin = 4;
    var cell = 8;
    var canvas = document.createElement('canvas');
    canvas.width = canvas.height = (count + margin * 2) * cell;
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', '인증 앱 등록용 QR 코드');

    var context = canvas.getContext('2d');
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, canvas.width, canvas.height);
    context.fillStyle = '#000000';
    for (var row = 0; row < count; row++) {
        for (var col = 0; col < count; col++) {
            if (qr.isDark(row, col)) {
                context.fillRect((col + margin) * cell, (row + margin) * cell, cell, cell);
            }
        }
    }
    box.appendChild(canvas);
}());
