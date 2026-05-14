<?php
namespace App\Crest;

class CRest
{
    const VERSION = '1.36';
    const BATCH_COUNT = 50;
    const TYPE_TRANSPORT = 'json';

    /**
     * Send a cURL request
     *
     * @var $arParams array
     * $arParams = [
     *      'method'    => 'some rest method',
     *      'params'    => []//array params of method
     * ];
     * @var $webhookUrl string optional webhook URL
     * @return mixed array|string|boolean curl-return or error
     */
    protected static function callCurl($arParams, $webhookUrl = null)
    {
        if (!function_exists('curl_init')) {
            return [
                'error' => 'error_php_lib_curl',
                'error_information' => 'need install curl lib'
            ];
        }

        if ($webhookUrl !== null) {
            $url = $webhookUrl . $arParams['method'] . '.' . static::TYPE_TRANSPORT;
        } else {
            return [
                'error' => 'no_webhook_url',
                'error_information' => 'Webhook URL is required'
            ];
        }

        $sPostFields = http_build_query($arParams['params']);

        try {
            $obCurl = curl_init();
            curl_setopt($obCurl, CURLOPT_URL, $url);
            curl_setopt($obCurl, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($obCurl, CURLOPT_POSTREDIR, 10);
            curl_setopt($obCurl, CURLOPT_USERAGENT, 'Bitrix24 CRest PHP ' . static::VERSION);
            if ($sPostFields) {
                curl_setopt($obCurl, CURLOPT_POST, true);
                curl_setopt($obCurl, CURLOPT_POSTFIELDS, $sPostFields);
            }
            curl_setopt(
                $obCurl, CURLOPT_FOLLOWLOCATION, (isset($arParams['followlocation']))
                ? $arParams['followlocation'] : 1
            );
            if (defined("C_REST_IGNORE_SSL") && C_REST_IGNORE_SSL === true) {
                curl_setopt($obCurl, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($obCurl, CURLOPT_SSL_VERIFYHOST, false);
            }
            $out = curl_exec($obCurl);
            $info = curl_getinfo($obCurl);
            if (curl_errno($obCurl)) {
                $info['curl_error'] = curl_error($obCurl);
            }
            if (static::TYPE_TRANSPORT == 'xml' && (!isset($arParams['this_auth']) || $arParams['this_auth'] != 'Y')) {
                $result = $out;
            } else {
                $result = static::expandData($out);
            }
            curl_close($obCurl);

            if (!empty($result['error'])) {
                $arErrorInform = [
                    'expired_token' => 'expired token, cant get new auth? Check access oauth server.',
                    'invalid_token' => 'invalid token, need reinstall application',
                    'invalid_grant' => 'invalid grant, check out define C_REST_CLIENT_SECRET or C_REST_CLIENT_ID',
                    'invalid_client' => 'invalid client, check out define C_REST_CLIENT_SECRET or C_REST_CLIENT_ID',
                    'QUERY_LIMIT_EXCEEDED' => 'Too many requests, maximum 2 query by second',
                    'ERROR_METHOD_NOT_FOUND' => 'Method not found! You can see the permissions of the application: CRest::call(\'scope\')',
                    'NO_AUTH_FOUND' => 'Some setup error b24, check in table "b_module_to_module" event "OnRestCheckAuth"',
                    'INTERNAL_SERVER_ERROR' => 'Server down, try later'
                ];
                if (!empty($arErrorInform[$result['error']])) {
                    $result['error_information'] = $arErrorInform[$result['error']];
                }
            }
            if (!empty($info['curl_error'])) {
                $result['error'] = 'curl_error';
                $result['error_information'] = $info['curl_error'];
            }

            return $result;
        } catch (Exception $e) {
            return [
                'error' => 'exception',
                'error_exception_code' => $e->getCode(),
                'error_information' => $e->getMessage(),
            ];
        }
    }

    /**
     * Generate a request for callCurl()
     *
     * @var $method string
     * @var $params array method params
     * @var $webhookUrl string optional webhook URL
     * @return mixed array|string|boolean curl-return or error
     */
    public static function call($method, $params = [], $webhookUrl = null)
    {
        $arPost = [
            'method' => $method,
            'params' => $params
        ];
        if (defined('C_REST_CURRENT_ENCODING')) {
            $arPost['params'] = static::changeEncoding($arPost['params']);
        }

        $result = static::callCurl($arPost, $webhookUrl);
        return $result;
    }

    /**
     * @var $data mixed
     * @var $encoding boolean true - encoding to utf8, false - decoding
     *
     * @return string json_encode with encoding
     */
    protected static function changeEncoding($data, $encoding = true)
    {
        if (is_array($data)) {
            $result = [];
            foreach ($data as $k => $item) {
                $k = static::changeEncoding($k, $encoding);
                $result[$k] = static::changeEncoding($item, $encoding);
            }
        } else {
            if ($encoding) {
                $result = iconv(C_REST_CURRENT_ENCODING, "UTF-8//TRANSLIT", $data);
            } else {
                $result = iconv("UTF-8", C_REST_CURRENT_ENCODING, $data);
            }
        }

        return $result;
    }

    /**
     * @var $data mixed
     * @var $debag boolean
     *
     * @return string json_encode with encoding
     */
    protected static function wrapData($data, $debag = false)
    {
        if (defined('C_REST_CURRENT_ENCODING')) {
            $data = static::changeEncoding($data, true);
        }
        $return = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        if ($debag) {
            $e = json_last_error();
            if ($e != JSON_ERROR_NONE) {
                if ($e == JSON_ERROR_UTF8) {
                    return 'Failed encoding! Recommended \'UTF - 8\' or set define C_REST_CURRENT_ENCODING = current site encoding for function iconv()';
                }
            }
        }

        return $return;
    }

    /**
     * @var $data mixed
     * @var $debag boolean
     *
     * @return string json_decode with encoding
     */
    protected static function expandData($data)
    {
        $return = json_decode($data, true);
        if (defined('C_REST_CURRENT_ENCODING')) {
            $return = static::changeEncoding($return, false);
        }
        return $return;
    }
}