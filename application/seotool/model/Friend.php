<?php
namespace app\seotool\model;

use think\Model;

/**
 * 虚拟网友模型
 */
class Friend extends Model
{
    protected $name = 'seotool_friend';
    protected $autoWriteTimestamp = true;
}
