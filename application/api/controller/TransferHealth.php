<?php

namespace app\api\controller;

use app\common\controller\Api;
use think\Config;

class TransferHealth extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 本地环境自检：验证证书、密钥、签名能力与序列号解析
     */
    public function status()
    {
        $root = realpath(APP_PATH . '..');
        $wechat = config('wechat') ?: [];
        $pay = isset($wechat['pay']) ? $wechat['pay'] : [];
        $mini = isset($wechat['miniprogram']) ? $wechat['miniprogram'] : [];

        $mchId = $pay['mch_id'] ?? '';
        $apiKey = $pay['key'] ?? '';
        $certPath = $pay['cert_path'] ?? '';
        $keyPath = $pay['key_path'] ?? '';

        $checks = [
            'app_root' => $root,
            'miniprogram_appid' => $mini['appid'] ?? '',
            'mch_id_present' => $mchId !== '',
            'api_key_present' => $apiKey !== '',
            'cert_path' => $certPath,
            'key_path' => $keyPath,
            'cert_exists' => is_file($certPath),
            'key_exists' => is_file($keyPath),
        ];

        // 读取证书并解析序列号
        $serialNo = null;
        $serialError = null;
        if (is_file($certPath)) {
            try {
                $content = @file_get_contents($certPath);
                if ($content) {
                    $parsed = @openssl_x509_parse($content);
                    if ($parsed && isset($parsed['serialNumberHex'])) {
                        $serialNo = strtoupper($parsed['serialNumberHex']);
                    } elseif ($parsed && isset($parsed['serialNumber'])) {
                        // 兼容没有serialNumberHex的情况
                        $serialNo = strtoupper(dechex($parsed['serialNumber']));
                    } else {
                        $serialError = '证书无序列号字段';
                    }
                } else {
                    $serialError = '无法读取证书文件';
                }
            } catch (\Exception $e) {
                $serialError = $e->getMessage();
            }
        } else {
            $serialError = '证书文件不存在';
        }

        // 私钥签名能力检查
        $signOk = false;
        $signError = null;
        $signature = null;
        if (is_file($keyPath)) {
            try {
                $privateKey = @file_get_contents($keyPath);
                if ($privateKey) {
                    $str = "GET\n/v3/fund-app/mch-transfer/transfer-bills\n" . time() . "\nnonce-" . mt_rand() . "\n\n";
                    $sig = '';
                    if (@openssl_sign($str, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
                        $signOk = true;
                        $signature = base64_encode($sig);
                    } else {
                        $signError = 'openssl_sign失败，请检查私钥格式是否为PEM';
                    }
                } else {
                    $signError = '无法读取私钥文件';
                }
            } catch (\Exception $e) {
                $signError = $e->getMessage();
            }
        } else {
            $signError = '私钥文件不存在';
        }

        // 汇总结果
        $result = [
            'root' => $root,
            'config_loaded' => !empty($wechat),
            'checks' => $checks,
            'serial_no' => $serialNo,
            'serial_error' => $serialError,
            'sign_ok' => $signOk,
            'signature_example' => $signature,
            'sign_error' => $signError,
        ];

        // 判定整体是否就绪
        $ready = $checks['mch_id_present'] && $checks['api_key_present'] && $checks['cert_exists'] && $checks['key_exists'] && $signOk && ($serialNo !== null);

        if ($ready) {
            $this->success('环境就绪，可进行实际转账调用', $result);
        } else {
            $this->error('环境未就绪，请根据返回信息排查', $result);
        }
    }
}