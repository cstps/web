<?php
require_once('include/db_info.inc.php');
        //ob_clean()은 출력 버퍼를 비운다. 비우지 않으면 gif가 보이지 않을 수 있다
        ob_clean(); 
	/****************************************
	*  확인코드 v0.9
	*  Powerd by awaysoft.com
	*  이 파일은 GPLv3로 공개되었다
	*  2011-07-15
	****************************************/
	/* $len은 글자 수, $type은 종류(a: 글자와 숫자, c: 글자, n: 숫자). 헷갈리기 쉬운 글자는 뺐다  */
	function get_rand_string($len=4, $type="n"){
		if ($len < 0) $len = 4;
		if ($type == 'a') $chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz023456789';
		else if ($type == 'c') $chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz';
		else if ($type == 'n') $chars = '0123456789';
		else $chars = '0123456789';
		
		$result = '';
		for ($i = 0; $i < $len; $i ++){
			$index = mt_rand(0, strlen($chars) - 1);
			$result .= substr($chars, $index, 1);
		}
		return $result;
	}
	
   header("Expires: Mon, 26 Jul 1997 05:00:00 GMT");
header("Last-Modified: ".gmdate("D, d M Y H:i:s")." GMT");
header("Cache-Control: no-cache, must-revalidate");
header("Pramga: no-cache");

	
	/* 이미지 형식, 글자 수, 종류  */
	$imgtype = 'gif';
	$len = 4;
	$vcodetype = 'n';
	
	$width = 15 * $len;
	$height = 24;
	/* 무작위 글자를 만들어 SESSION에 저장 */
	$vcode = get_rand_string($len, $vcodetype);
	$_SESSION[$OJ_NAME.'_'.'vcode'] = $vcode;
	header("Content-type: image/".$imgtype);
	
	if($imgtype != 'gif' && function_exists('imagecreatetruecolor')){
		$im = imagecreatetruecolor($width, $height);
	}else{
		$im = imagecreate($width, $height);
	}
	
	$r = mt_rand(0, 255);
	$g = mt_rand(0, 255);
	$b = mt_rand(0, 255);
	/* 배경색 만들기  */
	$backColor = ImageColorAllocate($im, $r, $g, $b);
	/* 테두리 색 만들기  */
	$borderColor = ImageColorAllocate($im, 0, 0, 0);
	/* 방해 점 색 만들기  */
	$pointColor = ImageColorAllocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255));
	
	/* 배경 위치  */
	imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $backColor);
	/* 테두리 위치  */
	imagerectangle($im, 0, 0, $width - 1, $height - 1, $borderColor);
	
	/* 글자 색(배경의 반대색) */
	$stringColor = ImageColorAllocate($im, 255 - $r, 255 - $g, 255 - $b);
	
	/* 방해 점 찍기  */
	$pointNumber = mt_rand($len * 25, $len * 50);
	for($i=0; $i<=$pointNumber; $i++){
		$pointX = mt_rand(2,$width-2);
		$pointY = mt_rand(2,$height-2);
		imagesetpixel($im, $pointX, $pointY, $pointColor);
	}
	
	imagettftext($im, 15, 0, 4, 20, $stringColor, "include/Vera.ttf", $vcode);
	$image_out = 'Image' . $imgtype;
	$image_out($im);
	@ImageDestroy($im);
?>
