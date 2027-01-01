<?php include __DIR__ . '/header.php'; ?>

<div class="ui middle aligned center aligned grid" style="min-height: 500px;">
  <div class="column" style="max-width: 450px">
    <h2 class="ui header">새 비밀번호 정하기</h2>

    <div class="ui info message" style="text-align: left;">
      <p>안전을 위해 모든 회원의 비밀번호를 바꾸고 있습니다. 새 비밀번호를 정하면 바로 로그인됩니다.</p>
      <p>다른 사이트에서도 지금 비밀번호를 쓰고 있다면 그곳의 비밀번호도 바꿔 주세요.</p>
    </div>

    <?php if ($renew_error !== '') { ?>
      <div class="ui negative message" role="alert"><?php echo htmlspecialchars($renew_error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>

    <form class="ui large form" action="password_renew.php" method="post" style="text-align: left;">
      <div class="ui segment">
        <div class="field">
          <label for="renew-user">아이디</label>
          <input id="renew-user" name="username" type="text" autocomplete="username" readonly
            value="<?php echo htmlspecialchars($user_id, ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="field">
          <label for="renew-password">새 비밀번호</label>
          <input id="renew-password" name="password" type="password" autocomplete="new-password"
            minlength="<?php echo OJ_PASSWORD_MIN_LENGTH; ?>" maxlength="200" required autofocus aria-describedby="renew-rule">
          <small id="renew-rule">영문자와 숫자를 넣어 <?php echo OJ_PASSWORD_MIN_LENGTH; ?>자 이상. 아이디와 지금 비밀번호는 쓸 수 없습니다.</small>
        </div>
        <div class="field">
          <label for="renew-repeat">새 비밀번호 확인</label>
          <input id="renew-repeat" name="password_repeat" type="password" autocomplete="new-password" maxlength="200" required>
        </div>
        <?php require __DIR__ . '/../../include/set_post_key.php'; ?>
        <button type="submit" class="ui fluid large primary button">저장하고 로그인</button>
      </div>
    </form>
  </div>
</div>

<?php include __DIR__ . '/footer.php'; ?>
