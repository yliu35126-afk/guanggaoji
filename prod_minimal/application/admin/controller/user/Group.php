<?php
namespace app\admin\controller\user;

use app\common\controller\Backend;

/**
 * 会员分组管理
 */
class Group extends Backend
{
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = model('UserGroup');
    }

    public function index()
    {
        return $this->view->fetch();
    }
}
