<?php $show_title="온라인정보 - $OJ_NAME"; ?>
<?php include("template/$OJ_TEMPLATE/header.php");?>

<div class="padding">
	<?php	
		if(isset($_SESSION[$OJ_NAME.'_'.'administrator'])){
	?>
  <form class="ui mini form" role="form" style="margin-bottom: 25px; text-align: right; ">
    <div class="ui action left icon input inline" style="width: 180px; margin-right: 77px; ">
      <i class="search icon"></i><input name="search" placeholder="IP" type="text">
      <button class="ui mini button" type="submit">찾기</button>
    </div>
  </form>
	<?php
		}
	?>

	    <table class="ui very basic center aligned table" style="table-layout: fixed; ">
	        <thead>
	        <tr>
			<th>ip</th>
			<th>uri</th>
			<th>refer</th>
			<th>stay time</th>
			<th>user agent</th>
	        </tr>
	        </thead>
	        <tbody>

		<?php 
		foreach($users as $u){
			 if(is_array($u)){
		?>
		<tr>
			<td><?php $l = $ip->getlocation($u['ip']);
				// 위치 자료가 없으면 배열이 아닌 값이 온다.
				$l = (is_array($l) ? $l : array()) + array('area' => '', 'country' => '');
				echo htmlspecialchars((string)$u['ip'],ENT_QUOTES,'UTF-8').'<br />';
				if(strlen(trim($l['area']))==0)
					echo $l['country'];
				else
					echo $l['area'].'@'.$l['country'];
		            ?>
			</td>
			<td><?php echo htmlspecialchars((string)$u['uri'],ENT_QUOTES,'UTF-8',false)?></td>
			<td><?php echo htmlspecialchars((string)$u['refer'],ENT_QUOTES,'UTF-8',false)?></td>
			<td><?php echo sprintf("%dmin %dsec",($u['lastmove']-$u['firsttime'])/60,($u['lastmove']-$u['firsttime']) % 60)?></td>
			<td><?php echo htmlspecialchars((string)$u['ua'],ENT_QUOTES,'UTF-8',false)?></td>
		</tr>
		<?php 
				}
			}
		?>	

	        </tbody>
	    </table>



	    <table class="ui very basic center aligned table" style="table-layout: fixed; ">
	        <thead>
	        <tr>
         		<th>UserID</th>
			<th>Password</th>
			<th>IP</th>
			<th>Time</th>
	        </tr>
	        </thead>
	        <tbody>
			<?php 
				foreach($view_online as $row){
					echo "<tr>";
					foreach($row as $table_cell){
						echo "<td>";
						echo "\t".$table_cell;
						echo "</td>";
					}
					echo "</tr>";
				}
			?>

	        </tbody>
	    </table>


</div>

<?php include("template/$OJ_TEMPLATE/footer.php");?>
