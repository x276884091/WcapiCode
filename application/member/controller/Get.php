<?php 

namespace app\member\controller;
use think\Controller;
use think\Db; //如果有操作表要引入
use think\facade\Log;

class Get extends controller {
	
	// 未读系统消息检测
	public function get_message_count() {
		$uid = input('uid');
		$inputtime = strtotime('-7 day', time()); //7天内发布的
		$message = Db::name('message_group')->where('create_time','>',$inputtime)->select();
		if($message) {
			$countercg = 0;
			foreach ($message as $data) {
				$mes_count = Db::name('message_data')->where('userid',$uid)->where('group_message_id',$data['id'])->value('id');
				if(!$mes_count) {
					$countercg++; // 递增计数器
				}
			}
			return json(['count' => $countercg]); // 返回JSON响应
		}else{
			return json(['count' => 0]); // 返回JSON响应
		}
	}
}
