<?php
/*
 * 만 14세 미만 학생의 보호자 동의 안내. 수업 목록(course_list.php)과 학생 관리(course_students.php)가 불러온다.
 * 동의서는 template/syzoj/files/parental-consent.docx, .pdf
 */
$consent_file = '/template/syzoj/files/parental-consent';
?>
<div class="ui info message" style="display:block;">
    <div class="header">만 14세 미만 학생은 보호자의 서면 동의를 받은 뒤 등록해 주세요</div>
    <p>보통 중학교 1학년과 생일이 지나지 않은 2학년이 해당합니다. 고등학생에게는 필요하지 않습니다.
        동의서 내려받기: <a href="<?= $consent_file ?>.docx?v=2" download="보호자 동의서 (14세미만).docx">Word</a>,
        <a href="<?= $consent_file ?>.pdf?v=2" download="보호자 동의서 (14세미만).pdf">PDF</a></p>
    <details>
        <summary style="cursor:pointer;">동의서 쓰는 방법</summary>
        <ol>
            <li>학기 초에 동의서를 나누어 주고 보호자의 서명을 받아 걷습니다.</li>
            <li><strong>‘동의합니다’에 표시하고 서명한 학생만</strong> 계정을 만들고 수업에 등록합니다.</li>
            <li>동의하지 않은 학생에게는 계정 없이 할 수 있는 활동을 안내합니다.</li>
            <li>동의서는 사이트에 올리지 말고 교사가 종이로 보관합니다. 수업이 끝나고 1년이 지나면 파기합니다.</li>
            <li>보호자가 동의를 철회하면 학생을 수업에서 빼고 사이트 운영자에게 계정 삭제를 요청합니다.</li>
        </ol>
    </details>
</div>
