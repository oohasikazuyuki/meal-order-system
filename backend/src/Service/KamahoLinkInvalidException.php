<?php
namespace App\Service;

/**
 * 食数管理システムとの連携が無効（kamaho 側で取り消された・その人の権限が外れた）。連携し直してもらう。
 */
class KamahoLinkInvalidException extends \RuntimeException
{
}
