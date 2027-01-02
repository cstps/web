<div
  id="ranking-area"
  style="overflow:auto;">

  <table
    id="rank"
    class="ui very basic center aligned table">
    <thead>
      <tr>
        <th width=5%>Rank</th>
        <th width=10%>User</th>
        <th width=10%>Nick</th>
        <th width=5%>Solved</th>
        <th width=5%>Penalty</th>
        <th>Total</th>
        <?php
        for ($i = 0; $i < $pid_cnt; $i++) {
          $score = isset($score_map[$i]) ? $score_map[$i] : 100;
          echo "<th><a href='problem.php?cid=$cid&pid=$i'>$PID[$i]<br/>($score)</a></th>";
        }
        ?>
      </tr>
    </thead>
    <tbody>
      <?php

      // 닉네임 열람 권한
      // - 관리자
      // - 해당 대회 관리자/생성자
      // - Course 관리교사(m{cid} 권한이 동기화된 경우)
      $can_see_nick = (
        isset($_SESSION[$OJ_NAME . '_administrator']) ||
        isset($_SESSION[$OJ_NAME . "_m$cid"])
      );

      $rank = 1;
      for ($i = 0; $i < $user_cnt; $i++) {
        $uuid = $U[$i]->user_id;
        $nick = $U[$i]->nick;
        $usolved = $U[$i]->solved;
        $is_me = ($uuid == $_SESSION[$OJ_NAME . '_user_id']);
        $can_see_detail = ($exam_mode != 1) || $can_see_all || $is_me;

        echo $i & 1 ? "<tr class=oddrow align=center>\n" : "<tr class=evenrow align=center>\n";

        echo "<td>";
        if ($nick[0] != "*") echo $rank++;
        else echo "*";
        echo "</td>";

        echo "<td>";
        if (isset($_GET['user_id']) && $uuid == $_GET['user_id'] && (oj_user_is_me($uuid) || oj_user_sees_all($cid))) echo "<td bgcolor=#ffff77>";
        echo oj_user_link($uuid, $cid);
        echo "</td>";

        // 닉네임
        echo "<td>";

        if ($can_see_nick) {
          echo "<a href=userinfo.php?user=" . urlencode($uuid) . ">"
            . htmlentities($nick, ENT_QUOTES, "UTF-8")
            . "</a>";
        } else {
          echo "-";
        }

        echo "</td>";

        // 통과 문제 수 
        echo '<td>' . oj_user_count($uuid, $usolved, '&cid=' . intval($cid), $cid) . '</td>';

        echo "<td>" . ($can_see_detail ? sec2str($U[$i]->time) : "-") . "</td>";
        echo "<td>" . ($can_see_detail ? round($U[$i]->total) : "-") . "</td>";


        for ($j = 0; $j < $pid_cnt; $j++) {
          $bg_color = "eeeeee";
          $score = isset($score_map[$j]) ? $score_map[$j] : 100;

          if (isset($U[$i]->p_ac_sec[$j]) && $U[$i]->p_ac_sec[$j] > 0) {
            $aa = 0x33 + $U[$i]->p_wa_num[$j] * 32;
            $aa = min($aa, 0xaa);
            $aa = dechex($aa);
            $bg_color = "$aa" . "ff" . "$aa";
            if ($uuid == $first_blood[$j]) $bg_color = "aaaaff";
          } else if (isset($U[$i]->p_wa_num[$j]) && $U[$i]->p_wa_num[$j] > 0) {
            $aa = 0xaa - $U[$i]->p_wa_num[$j] * 10;
            $aa = max($aa, 16);
            $aa = dechex($aa);
            $bg_color = "ff$aa$aa";
          }

          echo "<td class=well style='background-color:#$bg_color'>";
          if (isset($U[$i])) {
            if ($can_see_detail) {
              $wa = isset($U[$i]->p_wa_num[$j]) ? $U[$i]->p_wa_num[$j] : 0;
              $ac = isset($U[$i]->p_ac_sec[$j]) ? $U[$i]->p_ac_sec[$j] : 0;
              $submit_count = $ac > 0 ? $wa + 1 : $wa;

              if ($ac > 0) {
                echo "$score($submit_count)";
              } else if ($wa > 0) {
                $partial = intval(round($U[$i]->p_pass_rate[$j] * $score));
                echo "($partial)($submit_count)";
              } else {
                echo "";
              }
            } else {
              if (isset($U[$i]->p_ac_sec[$j]) && $U[$i]->p_ac_sec[$j] > 0)
                echo "✔";
              else if (isset($U[$i]->p_wa_num[$j]) && $U[$i]->p_wa_num[$j] > 0)
                echo "+";
              else
                echo "";
            }
          }

          echo "</td>";
        }
        echo "</tr>";
      }
      ?>
    </tbody>
  </table>
</div>