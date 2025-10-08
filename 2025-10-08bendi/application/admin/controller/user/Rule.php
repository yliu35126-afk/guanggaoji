<?php
namespace app\admin\controller\user;

use app\common\controller\Backend;

/**
 * 会员规则管理
 */
class Rule extends Backend
{
    public function index()
    {
        return $this->view->fetch();
    }
}
