<?php
namespace app\admin\controller;

use think\Controller;
use think\Db;

class TestApi extends Controller
{
    public function getWechatUsers()
    {
        try {
            $users = Db::name('user')
                ->field('id,openid,nickname,headimgurl,sex,createtime')
                ->order('createtime desc')
                ->limit(20)
                ->select();

            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'list' => $users,
                    'total' => count($users)
                ]
            ]);
        } catch (\Exception $e) {
            return json([
                'code' => 0,
                'msg' => '获取失败: ' . $e->getMessage(),
                'data' => null
            ]);
        }
    }
}