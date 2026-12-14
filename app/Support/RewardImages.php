<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class RewardImages
{
    public static function path(AuthenticatedUser $user,string $key):string
    {
        if(!Uuid::isValid($key))throw ApiException::validation(['image'=>'Invalid image.']);
        return dirname(__DIR__,2).'/.runtime/reward-images/'.$user->id.'/'.$key.'.webp';
    }
    public static function store(AuthenticatedUser $user,array $file):string
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||($file['size']??0)>5*1024*1024) {
            throw ApiException::validation(['image'=>'Choose a JPG, PNG or WebP image up to 5 MB.']);
        }
        $info=@getimagesize($file['tmp_name']);
        if(!$info||!in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$info[0]*$info[1]>12000000||max($info[0],$info[1])>4096) {
            throw ApiException::validation(['image'=>'Choose a valid image up to 4096 pixels and 12 megapixels.']);
        }
        $image=@imagecreatefromstring(file_get_contents($file['tmp_name']));
        if(!$image)throw ApiException::validation(['image'=>'This image could not be decoded.']);
        if(max($info[0],$info[1])>1600) {
            $scale=1600/max($info[0],$info[1]);$resized=imagescale($image,max(1,(int)round($info[0]*$scale)),max(1,(int)round($info[1]*$scale)));
            imagedestroy($image);$image=$resized;
        }
        $bytes=random_bytes(16);$bytes[6]=chr((ord($bytes[6])&15)|64);$bytes[8]=chr((ord($bytes[8])&63)|128);
        $hex=bin2hex($bytes);$key=substr($hex,0,8).'-'.substr($hex,8,4).'-'.substr($hex,12,4).'-'.substr($hex,16,4).'-'.substr($hex,20);
        $path=self::path($user,$key);$directory=dirname($path);
        if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory))throw new \RuntimeException('Image storage unavailable.');
        $saved=imagewebp($image,$path,80);imagedestroy($image);
        if(!$saved)throw new \RuntimeException('Image storage unavailable.');
        return $key;
    }
    public static function remove(AuthenticatedUser $user,string $key):void
    {
        $path=self::path($user,$key);
        if(is_file($path)&&!@unlink($path))error_log('MeroTask image cleanup failed.');
    }
}
