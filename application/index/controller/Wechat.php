<?php

namespace app\index\controller;

use think\Controller;
use think\Config;
use think\Log;
use think\Request;

/**
 * 微信网页授权与绑定OpenID
 */
class Wechat extends Controller
{
    /**
     * 发起公众号OAuth授权，获取openid用于绑定管理员
     */
    public function startBindAdmin()
    {
        // 优先读取 wechat.php 的 official 配置；若未配置，则回退读取系统设置（site）中的 wechat_* 字段
        $wx = Config::get('wechat');
        $site = Config::get('site');
        $official = isset($wx['official']) ? $wx['official'] : [];
        $appid = isset($official['appid']) && $official['appid'] !== ''
            ? $official['appid']
            : (isset($site['wechat_official_appid']) ? $site['wechat_official_appid'] : '');
        $callback = isset($official['oauth_callback']) && $official['oauth_callback'] !== ''
            ? $official['oauth_callback']
            : (isset($site['wechat_oauth_callback']) ? $site['wechat_oauth_callback'] : (request()->domain() . '/gWRGDVqZTd.php/index/wechat/oauthCallbackForAdmin'));

        if ($appid === '') {
            return json(['code' => 0, 'msg' => '未配置公众号AppID，无法进行网页授权']);
        }

        $redirectUri = urlencode($callback);
        $state = 'bind_admin_' . time();
        $scope = 'snsapi_base'; // 仅获取openid，无需弹框

        $oauthUrl = "https://open.weixin.qq.com/connect/oauth2/authorize?appid={$appid}&redirect_uri={$redirectUri}&response_type=code&scope={$scope}&state={$state}#wechat_redirect";

        // 重定向到微信授权页
        $this->redirect($oauthUrl);
    }

    /**
     * 公众号OAuth授权回调：用code换取openid并绑定到当前管理员
     */
    public function oauthCallbackForAdmin(Request $request)
    {
        $code = $request->param('code', '');
        if ($code === '') {
            return $this->error('缺少code');
        }

        // 同样做 site 配置的回退处理，保证系统设置页填写后即可使用
        $wx = Config::get('wechat');
        $site = Config::get('site');
        $official = isset($wx['official']) ? $wx['official'] : [];
        $appid = isset($official['appid']) && $official['appid'] !== ''
            ? $official['appid']
            : (isset($site['wechat_official_appid']) ? $site['wechat_official_appid'] : '');
        $secret = isset($official['secret']) && $official['secret'] !== ''
            ? $official['secret']
            : (isset($site['wechat_official_secret']) ? $site['wechat_official_secret'] : '');
        if ($appid === '' || $secret === '') {
            return $this->error('未配置公众号AppID或Secret');
        }

        // 通过code换取网页授权access_token与openid
        $url = 'https://api.weixin.qq.com/sns/oauth2/access_token?appid=' . $appid . '&secret=' . $secret . '&code=' . $code . '&grant_type=authorization_code';
        try {
            $resp = file_get_contents($url);
        } catch (\Exception $e) {
            Log::error('微信OAuth请求失败：' . $e->getMessage());
            return $this->error('微信授权请求失败');
        }

        $data = json_decode($resp, true);
        if (!is_array($data) || !isset($data['openid'])) {
            Log::error('微信OAuth解析失败：' . $resp);
            return $this->error('未能获取openid');
        }

        $openid = $data['openid'];

        // 前台控制器不依赖后台登录态，统一跳到绑定页进行绑定/确认
        return $this->redirect('/bind_wechat.html?openid=' . urlencode($openid));
    }
}