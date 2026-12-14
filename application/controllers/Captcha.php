<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Captcha extends CI_Controller
{
    public function image()
    {
        $this->load->helper('string');
        $kode = strtoupper(random_string('alnum', 5));
        $this->session->set_userdata('captcha_code', $kode);

        $width  = 120;
        $height = 40;

        $img = imagecreatetruecolor($width, $height);

        // Background soft
        $bg = imagecolorallocate($img, 235, 235, 235);
        imagefill($img, 0, 0, $bg);

        // Noise titik halus
        for ($i = 0; $i < 70; $i++) {
            $noise = imagecolorallocate($img, rand(180, 220), rand(180, 220), rand(180, 220));
            imagesetpixel($img, rand(0, $width), rand(0, $height), $noise);
        }

        // Garis tipis
        $line = imagecolorallocate($img, 180, 180, 180);
        imageline($img, 0, rand(10, 30), $width, rand(10, 30), $line);

        // Warna teks
        $txt = imagecolorallocate($img, 55, 65, 81);

        // Teks diacak posisi
        $x = 18;
        for ($i = 0; $i < strlen($kode); $i++) {
            imagestring(
                $img,
                5,
                $x,
                rand(8, 14),
                $kode[$i],
                $txt
            );
            $x += 18;
        }

        header('Content-Type: image/png');
        imagepng($img);
        imagedestroy($img);
        exit;
    }
}
