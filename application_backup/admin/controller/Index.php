<?php

namespace app\admin\controller;

use app\admin\model\AdminLog;
use app\common\controller\Backend;
use think\Config;
use think\Hook;
use think\Session;
use think\Validate;

/**
 * 后台首页
 * @internal
 */
class Index extends Backend
{

    protected $noNeedLogin = ['login'];
    protected $noNeedRight = ['index', 'logout'];
    protected $layout = '';

    public function _initialize()
    {
        parent::_initialize();
        //移除HTML标签
        $this->request->filter('trim,strip_tags,htmlspecialchars');
    }
    
    /**
     * 获取角色显示名称（转换为中文）
     * @param string $roleName 原始角色名称
     * @return string 中文角色名称
     */
    private function getRoleDisplayName($roleName)
    {
        // 角色名称映射表
        $roleMapping = [
            'Admin group' => '管理员',
            'Administrator' => '管理员',
            '管理员' => '管理员',
            '奖品供应商' => '奖品供应商',
            '实体商家' => '实体商家',
            '省代理' => '省代理',
            '市代理' => '市代理',
            '区县代理' => '区县代理',
            '设备购买者' => '设备购买者',
            '设备铺设者' => '设备铺设者'
        ];
        
        return isset($roleMapping[$roleName]) ? $roleMapping[$roleName] : $roleName;
    }

    /**
     * 后台首页
     */
    public function index()
    {
        $cookieArr = ['adminskin' => "/^skin\-([a-z\-]+)\$/i", 'multiplenav' => "/^(0|1)\$/", 'multipletab' => "/^(0|1)\$/", 'show_submenu' => "/^(0|1)\$/"];
        foreach ($cookieArr as $key => $regex) {
            $cookieValue = $this->request->cookie($key);
            if (!is_null($cookieValue) && preg_match($regex, $cookieValue)) {
                config('fastadmin.' . $key, $cookieValue);
            }
        }
        
        // 获取当前用户角色信息
        $userRole = '管理员'; // 默认角色
        if ($this->auth->isLogin()) {
            $groups = $this->auth->getGroups();
            if (!empty($groups)) {
                // 获取第一个角色组的名称作为显示角色
                $roleName = $groups[0]['name'];
                $userRole = $this->getRoleDisplayName($roleName);
            }
        }
        
        //左侧菜单
        list($menulist, $navlist, $fixedmenu, $referermenu) = $this->auth->getSidebar([
            'dashboard' => 'hot',
            'addon'     => ['new', 'red', 'badge'],
            'auth/rule' => __('Menu'),
        ], $this->view->site['fixedpage']);
        $action = $this->request->request('action');
        if ($this->request->isPost()) {
            if ($action == 'refreshmenu') {
                $this->success('', null, ['menulist' => $menulist, 'navlist' => $navlist]);
            }
        }
        $this->assignconfig('cookie', ['prefix' => config('cookie.prefix')]);
        $this->view->assign('menulist', $menulist);
        $this->view->assign('navlist', $navlist);
        $this->view->assign('fixedmenu', $fixedmenu);
        $this->view->assign('referermenu', $referermenu);
        $this->view->assign('userRole', $userRole);
        $this->view->assign('title', __('Home'));
        return $this->view->fetch();
    }

    /**
     * 管理员登录
     */
    public function login()
    {
        $url = $this->request->get('url', '', 'url_clean');
        // 统一后台登录成功默认跳转到后台首页
        // 当未指定或历史默认为前台相对路径时，改为完整后台路径
        if (!$url || $url === 'index/index') {
            $url = url('admin/index/index');
        }
        if ($this->auth->isLogin()) {
            $this->success(__("You've logged in, do not login again"), $url);
        }
        //保持会话有效时长，单位:小时
        $keeyloginhours = 24;
        if ($this->request->isPost()) {
            $username = $this->request->post('username');
            $password = $this->request->post('password', '', null);
            $keeplogin = $this->request->post('keeplogin');
            $token = $this->request->post('__token__');
            // 统一判断是否需要返回JSON（兼容非严格Ajax环境）
            $accept = $this->request->header('accept');
            $xrw = $this->request->header('x-requested-with');
            $isAjaxLike = $this->request->isAjax() || (is_string($xrw) && strtolower($xrw) === 'xmlhttprequest') || (is_string($accept) && stripos($accept, 'application/json') !== false);
            $rule = [
                'username'  => 'require|length:3,30',
                'password'  => 'require|length:3,30',
                '__token__' => 'require|token',
            ];
            $data = [
                'username'  => $username,
                'password'  => $password,
                '__token__' => $token,
            ];
            /*if (Config::get('fastadmin.login_captcha')) {
                $rule['captcha'] = 'require|captcha';
                $data['captcha'] = $this->request->post('captcha');
            }*/
            $validate = new Validate($rule, [], ['username' => __('Username'), 'password' => __('Password'), 'captcha' => __('Captcha')]);
            $result = $validate->check($data);
            if (!$result) {
                if ($isAjaxLike) {
                    return json(['code' => 0, 'msg' => $validate->getError(), 'url' => $url, 'data' => ['token' => $this->request->token()], 'time' => time()]);
                }
                $this->error($validate->getError(), $url, ['token' => $this->request->token()]);
            }
            AdminLog::setTitle(__('Login'));
            $result = $this->auth->login($username, $password, $keeplogin ? $keeyloginhours * 3600 : 0);
            if ($result === true) {
                Hook::listen("admin_login_after", $this->request);
                if ($isAjaxLike) {
                    return json([
                        'code' => 1,
                        'msg' => __('Login successful'),
                        'url' => $url,
                        'data' => ['url' => $url, 'id' => $this->auth->id, 'username' => $username, 'avatar' => $this->auth->avatar],
                        'time' => time()
                    ]);
                }
                $this->success(__('Login successful'), $url, ['url' => $url, 'id' => $this->auth->id, 'username' => $username, 'avatar' => $this->auth->avatar]);
            } else {
                $msg = $this->auth->getError();
                $msg = $msg ? $msg : __('Username or password is incorrect');
                if ($isAjaxLike) {
                    return json(['code' => 0, 'msg' => $msg, 'url' => $url, 'data' => ['token' => $this->request->token()], 'time' => time()]);
                }
                $this->error($msg, $url, ['token' => $this->request->token()]);
            }
        }

        // 根据客户端的cookie,判断是否可以自动登录
        if ($this->auth->autologin()) {
            Session::delete("referer");
            $this->redirect($url);
        }
        $background = Config::get('fastadmin.login_background');
        $background = $background ? (stripos($background, 'http') === 0 ? $background : config('site.cdnurl') . $background) : '';
        $this->view->assign('keeyloginhours', $keeyloginhours);
        $this->view->assign('background', $background);
        $this->view->assign('title', __('Login'));
        Hook::listen("admin_login_init", $this->request);
        return $this->view->fetch();
    }

    /**
     * 兼容旧菜单/链接：/admin/index/wechat
     * 某些历史菜单可能指向 Index->wechat()，这里统一重定向到系统配置页面的微信分组
     */
    public function wechat()
    {
        // 未登录则先要求登录
        if (!$this->auth->isLogin()) {
            $this->error(__('Please login first'), url('admin/index/login'));
        }

        // 系统配置主页（前端可通过 URL hash 激活 WeChat 标签）
        $target = url('admin/general.config/index');

        // Ajax/接口请求返回JSON；普通请求直接重定向
        if ($this->request->isAjax()) {
            return json(['code' => 1, 'msg' => 'ok', 'url' => $target . '#tab-wechat', 'time' => time()]);
        }
        $this->redirect($target . '#tab-wechat');
    }

    /**
     * 退出登录
     */
    public function logout()
    {
        // 统一判断是否Ajax或期望JSON
        $accept = $this->request->header('accept');
        $xrw = $this->request->header('x-requested-with');
        $isAjaxLike = $this->request->isAjax() || (is_string($xrw) && strtolower($xrw) === 'xmlhttprequest') || (is_string($accept) && stripos($accept, 'application/json') !== false);

        if ($this->request->isPost()) {
            $this->auth->logout();
            Hook::listen("admin_logout_after", $this->request);
            // Ajax/接口场景：返回JSON；普通场景：直接重定向到登录页
            if ($isAjaxLike) {
                return json(['code' => 1, 'msg' => __('Logout successful'), 'url' => url('admin/index/login'), 'time' => time()]);
            }
            return $this->redirect(url('admin/index/login'));
        }

        // GET 访问退出：不再展示JSON或自动提交表单，直接退出并重定向到登录页
        $this->auth->logout();
        Hook::listen("admin_logout_after", $this->request);
        return $this->redirect(url('admin/index/login'));
    }

}
