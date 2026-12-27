<?php namespace Car\Car\Controllers;

use Backend\Classes\Controller;
use BackendMenu;
use Carbon\Carbon;

class GeneralReports extends Controller
{
    /**
     * API Key الموحد
     */
    protected $apiKey = 'jaber_jindar_12122121';

    /**
     * روابط المشاريع
     */
    protected $endpoints = [
        'station' => [
            'url'      => 'https://station.jindar.net/api/monthly-finance',
            'name'     => 'محطة الوقود',
            'currency' => 'SYP',
        ],
        'sewing' => [
            'url'      => 'https://sewing.jindar.net/api/sewing-report',
            'name'     => 'الخياطة',
            'currency' => 'USD',
        ],
        'printer' => [
            'url'      => 'http://printer.jindar.net/api/printer-report',
            'name'     => 'الطباعة',
            'currency' => 'USD',
        ],
        'constructions' => [
            'url'      => 'https://constructions.jindar.net/api/construction-report',
            'name'     => 'الإنشاءات',
            'currency' => 'USD',
        ],
    ];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Car.Car', 'reports', 'general-reports');

        $this->addCss('/plugins/car/car/assets/css/general-reports.css');
    }

    public function index()
    {
        $this->pageTitle = 'التقارير الموحّدة';

        $this->vars['today']        = date('Y-m-d');
        $this->vars['firstOfMonth'] = date('Y-m-01');
        $this->vars['currentMonth'] = date('Y-m');
        $this->vars['currentYear']  = date('Y');
        $this->vars['defaultRate']  = 15000;
        $this->vars['projects']     = $this->endpoints;
    }

    // ================================================================
    //  اختبار الاتصالات (للتشخيص)
    // ================================================================
    public function onTestConnections()
    {
        $results = [];
        $testMonth = date('Y-m');

        foreach ($this->endpoints as $key => $endpoint) {
            $start = microtime(true);

            // station لا يدعم type — استخدم month فقط
            $params = ($key === 'station')
                ? ['month' => $testMonth]
                : ['type' => 'monthly', 'month' => $testMonth];

            $res = $this->fetchApi($endpoint['url'], $params);
            $elapsed = round((microtime(true) - $start) * 1000);

            $results[$key] = [
                'name'             => $endpoint['name'],
                'url'              => $endpoint['url'] . '?' . http_build_query($params),
                'status'           => !empty($res['success']) ? 'ok' : 'error',
                'http_code'        => $res['_http_code'] ?? null,
                'response_time_ms' => $elapsed,
                'message'          => $res['message'] ?? (!empty($res['success']) ? 'OK' : 'فشل'),
            ];
        }

        return [
            'success'          => true,
            'php_version'      => PHP_VERSION,
            'curl_available'   => function_exists('curl_init'),
            'guzzle_available' => class_exists('\GuzzleHttp\Client'),
            'results'          => $results,
        ];
    }

    // ================================================================
    //  جلب التقارير الموحدة
    // ================================================================
    public function onGetUnifiedReport()
    {
        try {
            $type = post('type', 'monthly');
            $rate = (float) post('rate', 15000);
            if ($rate <= 0) $rate = 15000;

            [$start, $end] = $this->resolvePeriod($type);
            $params = $this->buildParams($type);

            $results = [];
            $errors  = [];

            foreach ($this->endpoints as $key => $endpoint) {
                try {
                    // station لا يدعم daily/custom — نستخدم month فقط
                    if ($key === 'station' && in_array($type, ['daily', 'custom'])) {
                        $res = $this->fetchApi($endpoint['url'], ['month' => $start->format('Y-m')]);
                    } else {
                        $res = $this->fetchApi($endpoint['url'], $params);
                    }

                    $results[$key] = $res;

                    if (empty($res['success'])) {
                        $errors[] = [
                            'project' => $endpoint['name'],
                            'message' => $res['message'] ?? 'Unknown error',
                        ];
                    }
                } catch (\Throwable $e) {
                    $results[$key] = [
                        'success' => false,
                        'message' => $e->getMessage(),
                        'data'    => null,
                    ];
                    $errors[] = [
                        'project' => $endpoint['name'],
                        'message' => $e->getMessage(),
                    ];
                }
            }

            return [
                'success' => true,
                'data' => [
                    'period' => [
                        'type'  => $type,
                        'start' => $start->toDateString(),
                        'end'   => $end->toDateString(),
                    ],
                    'rate'          => $rate,
                    'station'       => $results['station']       ?? null,
                    'sewing'        => $results['sewing']        ?? null,
                    'printer'       => $results['printer']       ?? null,
                    'constructions' => $results['constructions'] ?? null,
                    'errors'        => $errors,
                ],
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Handler error: ' . $e->getMessage(),
                'file'    => $e->getFile() . ':' . $e->getLine(),
            ];
        }
    }

    // ================================================================
    //  جلب API واحد — cURL أولاً ثم Guzzle
    // ================================================================
    protected function fetchApi($url, $params)
    {
        $fullUrl = $url . '?' . http_build_query($params);

        // 1) جرّب cURL أولاً (مدمج في PHP — لا يحتاج تثبيت)
        if (function_exists('curl_init')) {
            return $this->curlFetch($fullUrl);
        }

        // 2) Fallback: Guzzle إذا كان مثبتاً
        if (class_exists('\GuzzleHttp\Client')) {
            return $this->guzzleFetch($url, $params);
        }

        return [
            'success' => false,
            'message' => 'لا يوجد cURL ولا Guzzle. ثبّت Guzzle: composer require guzzlehttp/guzzle',
            'data'    => null,
        ];
    }

    protected function curlFetch($fullUrl)
    {
        $ch = curl_init($fullUrl);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_HTTPHEADER     => [
                'X-API-Key: ' . $this->apiKey,
                'Accept: application/json',
                'User-Agent: GeneralReports/1.0',
            ],
        ]);

        $body       = curl_exec($ch);
        $statusCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error      = curl_error($ch);
        $errno      = curl_errno($ch);
        curl_close($ch);

        if ($body === false || $errno !== 0) {
            return [
                'success'    => false,
                'message'    => 'cURL error #' . $errno . ': ' . $error,
                'data'       => null,
                '_http_code' => $statusCode,
            ];
        }

        return $this->parseApiResponse($body, $statusCode, $fullUrl);
    }

    protected function guzzleFetch($url, $params)
    {
        try {
            $client = new \GuzzleHttp\Client([
                'timeout'         => 20,
                'connect_timeout' => 10,
                'verify'          => false,
                'http_errors'     => false,
            ]);

            $response = $client->get($url, [
                'headers' => [
                    'X-API-Key' => $this->apiKey,
                    'Accept'    => 'application/json',
                ],
                'query' => $params,
            ]);

            $statusCode = $response->getStatusCode();
            $body       = $response->getBody()->getContents();

            return $this->parseApiResponse($body, $statusCode, $url);

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Guzzle error: ' . $e->getMessage(),
                'data'    => null,
            ];
        }
    }

    protected function parseApiResponse($body, $statusCode, $url)
    {
        $data = json_decode($body, true);

        // إذا لم يكن JSON صالحاً (صفحة HTML / تسجيل دخول / خطأ)
        if (!is_array($data)) {
            $preview = trim(strip_tags(substr($body, 0, 300)));
            return [
                'success'    => false,
                'message'    => 'استجابة غير JSON (HTTP ' . $statusCode . ') — ربما الرابط خاطئ أو صفحة تسجيل دخول. المعاينة: ' . $preview,
                'data'       => null,
                '_http_code' => $statusCode,
                '_url'       => $url,
            ];
        }

        $data['_http_code'] = $statusCode;

        if (empty($data['success'])) {
            $data['message'] = $data['message'] ?? ('API returned success=false (HTTP ' . $statusCode . ')');
        }

        return $data;
    }

    // ================================================================
    //  بناء المعاملات
    // ================================================================
    protected function buildParams($type)
    {
        $params = ['type' => $type];

        switch ($type) {
            case 'daily':
                $params['date'] = post('date', date('Y-m-d'));
                break;
            case 'monthly':
                $params['month'] = post('month', date('Y-m'));
                break;
            case 'yearly':
                $params['year'] = post('year', date('Y'));
                break;
            case 'custom':
                $params['start_date'] = post('start_date', date('Y-m-01'));
                $params['end_date']   = post('end_date', date('Y-m-d'));
                break;
        }

        return $params;
    }

    protected function resolvePeriod($type)
    {
        switch ($type) {
            case 'daily':
                $d = post('date', date('Y-m-d'));
                return [Carbon::parse($d)->startOfDay(), Carbon::parse($d)->endOfDay()];

            case 'monthly':
                $m = post('month', date('Y-m'));
                $c = Carbon::parse($m . '-01');
                return [$c->copy()->startOfMonth(), $c->copy()->endOfMonth()];

            case 'yearly':
                $y = post('year', date('Y'));
                $c = Carbon::createFromDate((int) $y, 1, 1);
                return [$c->copy()->startOfYear(), $c->copy()->endOfYear()];

            case 'custom':
            default:
                $s = post('start_date', date('Y-m-01'));
                $e = post('end_date', date('Y-m-d'));
                return [Carbon::parse($s)->startOfDay(), Carbon::parse($e)->endOfDay()];
        }
    }
}