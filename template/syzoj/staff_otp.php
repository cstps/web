<?php
include __DIR__ . '/header.php';

$h = static function ($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
};
$code_field = static function ($id, $label) {
    ?>
    <div class="field">
      <label for="<?php echo $id; ?>"><?php echo $label; ?></label>
      <input id="<?php echo $id; ?>" name="code" type="text" inputmode="text" autocomplete="one-time-code"
        maxlength="16" required style="font-size: 1.3em; letter-spacing: .15em;">
    </div>
    <?php
};
?>
<link rel="stylesheet" href="/template/syzoj/css/staff-otp.css?v=1">

<main class="staff-otp">
  <h2 class="ui header"><?php
    echo array('setup' => '인증 앱 등록', 'verify' => '인증 번호 확인', 'codes' => '예비 번호 보관', 'manage' => '로그인 보호')[$otp_view];
  ?></h2>

  <?php if ($otp_error !== '') { ?>
    <div class="ui negative message" role="alert"><?php echo $h($otp_error); ?></div>
  <?php } ?>
  <?php if ($otp_notice !== '') { ?>
    <div class="ui positive message" role="status"><?php echo $h($otp_notice); ?></div>
  <?php } ?>

  <?php if ($otp_view === 'setup') { ?>
    <p><strong><?php echo $h($user_id); ?></strong> 계정은 관리 권한이 있어 로그인할 때 휴대전화의 인증 번호를 한 번 더 확인합니다. 처음 한 번만 등록하면 됩니다.</p>
    <form class="ui form segment" action="staff_otp.php" method="post">
      <ol>
        <li>휴대전화에 인증 앱을 설치합니다. Google Authenticator, Microsoft Authenticator 모두 무료입니다.</li>
        <li>앱에서 계정 추가를 누르고 아래 QR 코드를 찍습니다.
          <div class="staff-otp-qr" data-otp="<?php
            echo $h('otpauth://totp/' . rawurlencode('1024.kr:' . $user_id) . '?secret=' . $secret . '&issuer=1024.kr');
          ?>"></div>
          <details>
            <summary>QR 코드를 찍을 수 없을 때</summary>
            <p>앱에서 ‘설정 키 입력’을 고르고 아래 키를 넣습니다. 종류는 ‘시간 기준’입니다.</p>
            <code><?php echo $h(trim(chunk_split($secret, 4, ' '))); ?></code>
          </details>
        </li>
        <li>앱에 나온 6자리 번호를 입력합니다.</li>
      </ol>
      <?php $code_field('otp-code', '인증 번호'); ?>
      <div class="field"><label class="staff-otp-check"><input type="checkbox" name="remember" value="1"> 이 컴퓨터에서는 <?php echo OJ_STAFF_DEVICE_DAYS; ?>일 동안 묻지 않기 <small>여러 사람이 쓰는 컴퓨터에서는 고르지 마세요.</small></label></div>
      <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
      <button type="submit" class="ui fluid large primary button">등록</button>
    </form>

  <?php } elseif ($otp_view === 'verify') { ?>
    <form class="ui form segment" action="staff_otp.php" method="post">
      <p><strong><?php echo $h($user_id); ?></strong> 계정의 인증 앱에 나온 6자리 번호를 입력해 주세요.</p>
      <?php $code_field('otp-code', '인증 번호'); ?>
      <div class="field"><label class="staff-otp-check"><input type="checkbox" name="remember" value="1"> 이 컴퓨터에서는 <?php echo OJ_STAFF_DEVICE_DAYS; ?>일 동안 묻지 않기 <small>여러 사람이 쓰는 컴퓨터에서는 고르지 마세요.</small></label></div>
      <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
      <button type="submit" class="ui fluid large primary button">확인</button>
      <p class="staff-otp-help">휴대전화가 없으면 보관해 둔 예비 번호를 입력해도 됩니다. 예비 번호도 없으면 서버 관리자에게 등록 해제를 요청하세요.</p>
    </form>

  <?php } elseif ($otp_view === 'codes') { ?>
    <div class="ui segment">
      <p>휴대전화를 잃어버렸을 때 인증 번호 대신 쓰는 번호입니다. 하나를 한 번씩만 쓸 수 있습니다. <strong>지금만 보이므로</strong> 적거나 인쇄해서 휴대전화와 다른 곳에 보관해 주세요.</p>
      <ul class="staff-otp-codes"><?php foreach ($recovery_codes as $item) { ?><li><code><?php echo $h($item); ?></code></li><?php } ?></ul>
      <form action="staff_otp.php" method="post">
        <input type="hidden" name="action" value="continue">
        <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
        <button type="submit" class="ui fluid large primary button">보관했습니다. 계속하기</button>
      </form>
    </div>

  <?php } else { ?>
    <?php if ($recovery_codes) { ?>
      <div class="ui segment">
        <p><strong>지금만 보입니다.</strong> 적거나 인쇄해서 휴대전화와 다른 곳에 보관해 주세요.</p>
        <ul class="staff-otp-codes"><?php foreach ($recovery_codes as $item) { ?><li><code><?php echo $h($item); ?></code></li><?php } ?></ul>
      </div>
    <?php } ?>
    <div class="ui segment">
      <dl class="staff-otp-state">
        <dt>계정</dt><dd><?php echo $h($user_id); ?></dd>
        <dt>인증 앱</dt><dd><?php echo $registration ? $h($registration['created_at']) . '에 등록함' : '등록하지 않음'; ?></dd>
        <dt>남은 예비 번호</dt><dd><?php echo (int)($recovery_left[0]['n'] ?? 0); ?>개</dd>
        <dt>기억한 컴퓨터</dt><dd><?php echo (int)($device_count[0]['n'] ?? 0); ?>대</dd>
        <dt>지금 접속한 나라</dt><dd><?php
          $country = oj_staff_country();
          echo $country === 'KR' ? '한국' : ($country === '' ? '확인되지 않음' : $h($country));
        ?></dd>
      </dl>
    </div>
    <form class="ui form segment" action="staff_otp.php" method="post">
      <?php $code_field('otp-code', '지금 인증 번호 또는 예비 번호'); ?>
      <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
      <button type="submit" name="action" value="codes" class="ui button">예비 번호 새로 만들기</button>
      <button type="submit" name="action" value="reset" class="ui button">휴대전화 다시 등록</button>
    </form>
    <form class="ui segment" action="staff_otp.php" method="post">
      <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
      <button type="submit" name="action" value="devices" class="ui button">기억한 컴퓨터 모두 지우기</button>
    </form>
  <?php } ?>
</main>

<?php if ($otp_view === 'setup') { ?>
  <script src="/template/syzoj/tools/vendor/qrcode-generator-1.4.4.js"></script>
  <script src="/template/syzoj/js/staff-otp.js?v=1"></script>
<?php } ?>
<?php include __DIR__ . '/footer.php'; ?>
