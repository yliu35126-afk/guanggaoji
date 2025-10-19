<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 应用版本接口
 */
class App extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 返回最新版本信息，读取 public/apk/manifest.json
     */
    public function version()
    {
        $publicPath = realpath(dirname($_SERVER['SCRIPT_FILENAME']));
        $file = $publicPath . DIRECTORY_SEPARATOR . 'apk' . DIRECTORY_SEPARATOR . 'manifest.json';
        if (!is_file($file)) {
            return $this->error('manifest not found');
        }
        $json = json_decode(file_get_contents($file), true);
        if (!is_array($json) || !isset($json['latest'])) {
            return $this->error('manifest invalid');
        }
        return $this->success('ok', $json['latest']);
    }
}