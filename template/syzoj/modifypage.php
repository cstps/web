<?php include("template/$OJ_TEMPLATE/header.php"); ?>

<link rel="stylesheet" href="<?php echo $OJ_CDN_URL . $path_fix . "template/$OJ_TEMPLATE/js/" ?>/jquery-ui.css">
<script src="<?php echo $OJ_CDN_URL . $path_fix . "template/$OJ_TEMPLATE/js/" ?>/jquery-ui.min.js"></script>

<!-- jQuery UI Autocomplete -->
<script>
  $(function() {
    $.getJSON("/school_list.json", function(data) {
      // 자동완성 연결
      $("#school").autocomplete({
        source: data,
        minLength: 1,
        autoFocus: true
      });

      // 입력값이 유효한지 확인
      $('#school').on('change', function() {
        const inputVal = $(this).val().trim();
        if (!data.includes(inputVal)) {
          alert("목록에 있는 학교만 선택할 수 있습니다.");
          $(this).val('');
        }
      });
    });
  });
</script>

<div class="padding">
  <h1>사용자 정보수정</h1>
  <div class="ui error message" id="error" data-am-alert hidden>
    <p id="error_info"></p>
  </div>
  <form action="modify.php" method="post" role="form" class="ui form">
    <div class="field">
      <label for="username">사용자ID</label>
      <input class="form-control" placeholder="사용자ID를 입력하세요" disabled="disabled" type="text" value="<?php echo $_SESSION[$OJ_NAME . '_' . 'user_id'] ?>">
    </div>
    <?php require_once('./include/set_post_key.php'); ?>
    <div class="field">
      <label for="username">별명</label>
      <input name="nick" placeholder="별명을 입력하세요" type="text" disabled="disabled" value="<?php echo htmlentities($row['nick'], ENT_QUOTES, "UTF-8") ?>">
    </div>
    <div class="field">
      <label class="ui header">비밀번호*</label>
      <input name="opassword" placeholder="비밀번호를 입력하세요" type="password">
    </div>
    <div class="two fields">
      <div class="field">
        <label class="ui header">새비밀번호</label>
        <input name="npassword" placeholder="비밀번호를 변경할 경우만 입력하세요." type="password">
      </div>
      <div class="field">
        <label class="ui header">새비밀번호 확인</label>
        <input name="rptpassword" placeholder="비밀번호를 변경할 경우만 입력하세요." type="password">
      </div>
    </div>
    <div class="field">
      <label for="school">소속/학교</label>
      <input type="text" name="school" id="school" class="form-control"
        placeholder="학교명을 입력하세요"
        value="<?php echo htmlentities($row['school'], ENT_QUOTES, 'UTF-8'); ?>">
    </div>

    <!-- <div class="field">
                    <label for="email">이메일</label>
                    <input name="email" placeholder="이메일을 입력하세요" type="text" value="<?php echo htmlentities($row['email'], ENT_QUOTES, "UTF-8") ?>">
                </div> -->
    <?php if ($OJ_VCODE) { ?>
      <div class="field">
        <label for="vcode">확인코드*</label>
        <input name="vcode" class="form-control" placeholder="확인코드를 입력하세요" type="text">
        <img alt="click to change" src="vcode.php" onclick="this.src='vcode.php?'+Math.random()" height="30px">
      </div>
    <?php } ?>
    <button name="submit" type="submit" class="ui button">변경</button>
    <button name="submit" type="reset" class="ui button">초기화</button>
  </form>
</div>
<?php if ($OJ_SaaS_ENABLE && $domain == $DOMAIN) { ?>
  <div class="center"> <label>My OJ:</label>
    <form action="saasinit.php" method="post" role="form" class="ui form">
      <div class="field">
        <label for="template">템플릿</label>
        <select name="template" class="form-control">
          <option>bs3</option>
          <option>mdui</option>
          <option>syzoj</option>
          <option>sweet</option>
          <option>bshark</option>
          <option>mario</option>
        </select>
      </div>

      <div class="field">
        <label for="friendly">편의 단계</label>
        <select name="friendly" class="form-control">
          <option value=0>0=기본</option>
          <option value=1>1=0+중국 시간대</option>
          <option value=2>2=1+한국어 고정</option>
          <option value=3>3=2+비교 결과 보기, 확인코드 끄기</option>
          <option value=4>4=3+쪽지 켜기, 코드 자동 공유</option>
          <option value=5>5=4+시험 실행 켜기</option>
          <option value=6>6=5+로그인 유지</option>
          <option value=7>7=6+게시판 켜기</option>
          <option value=8>8=7+테스트 자료 내려받기 허용</option>
          <option value=9>9=8+손님 제출 허용</option>
        </select>
      </div>
      <button name="submit" type="submit" class="ui button">다시 초기화</button>
    </form>
  </div>
<?php } ?>

<?php include("template/$OJ_TEMPLATE/footer.php"); ?>