<?php
namespace app\biaodan\behavior;
use app\member\controller\MemberBase;
use think\Db; //如果有操作表要引入
use sys\Hooks as _Hooks;

class Hooks extends _Hooks{

    public function userSidenavAfter($content){
		//商户管理（shanghu）业务已废弃，钩子不再输出侧边栏入口
		//return $this->fetch('hooks/userSidenavAfter');

    }
}