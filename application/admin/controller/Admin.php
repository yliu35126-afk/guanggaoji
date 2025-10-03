<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Loader;

/**
 * 兼容控制器：转发到 auth/Admin
 * 用于修复菜单或旧链接指向 admin/admin 的情况
 */
class Admin extends Backend
{
    /**
     * 通用转发方法
     * 将当前调用的方法转发到 auth/Admin 同名方法
     *
     * @param string $method
     * @param array  $args
     * @return mixed
     */
    protected function forwardToAuth($method, $args = [])
    {
        // 获取实际控制器实例
        $controller = Loader::controller('auth/Admin');
        if (method_exists($controller, $method)) {
            return call_user_func_array([$controller, $method], $args);
        }
        abort(404, "Method not exists: auth/Admin/{$method}");
    }

    public function index()
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function add()
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function edit($ids = null)
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function del($ids = null)
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function multi($ids = null)
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function recyclebin()
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    public function withdraw()
    {
        return $this->forwardToAuth(__FUNCTION__, func_get_args());
    }

    // 移除旧的扫码绑定兼容方法：不再提供 /admin/admin/qrbind 入口


}