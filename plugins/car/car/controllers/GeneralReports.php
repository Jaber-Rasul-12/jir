<?php namespace Car\Car\Controllers;

use Backend\Classes\Controller;
use BackendMenu;
use Carbon\Carbon;
use GuzzleHttp\Client;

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
            'icon'     => 'icon-gas-pump',
        ],
        'sewing' => [
            'url'      => 'https://sewing.jindar.net/api/sewing-report',
            'name'     => 'الخياطة',
            'currency' => 'USD',
            'icon'     => 'icon-cut',
        ],
        'printer' => [
            'url'      => 'http://printer.jindar.net/api/printer-report',
            'name'     => 'الطباعة',
            'currency' => 'USD',
            'icon'     => 'icon-print',
        ],
        'constructions' => [
            'url'      => 'https://constructions.jindar.net/api/construction-report',
            'name'     => 'الإنشاءات',
            'currency' => 'USD',
            'icon'     => 'icon-building',
        ],
    ];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Car.Car', 'reports', 'general-reports');

        $this->addCss('/plugins/car/car/assets/css/general-reports.css');
        $this->addJs('/plugins/car/car/assets/js/general-reports.js');
        $this->addJs('https://cdnjs.cloudflare.com/ajax/libs/Chart.js/3.9.1/chart.min.js');
    }

    public function index()
    {
        $this->pageTitle = 'التقارير الموحّدة';

        $this->vars['today']         = date('Y-m-d');
        $this->vars['firstOfMonth']  = date('Y-m-01');
        $this->vars['currentMonth']  = date('Y-m');
        $this->vars['currentYear']   = date('Y');
        $this->vars['defaultRate']   = 15000;
        $this->vars['projects']      = $this->endpoints;
    }

    // ================================================================
    //  جلب التقارير من كل المشاريع
    // ================================================================
    public function onGetUnifiedReport()
    {
        $type = post('type', 'monthly');
        $rate = (float) post('rate', 15000);
        if ($rate <= 0) $rate = 15000;

        // تحديد الفترة
        [$start, $end] = $this->resolvePeriod($type);

        // بناء المعاملات لكل مشروع
        $params = $this->buildParams($type);

        // جلب البيانات من كل المشاريع
        $results = [];
        $errors  = [];

        foreach ($this->endpoints as $key => $endpoint) {
            // station لا يدعم daily/custom — نستخدم month من التاريخ
            if ($key === 'station' && in_array($type, ['daily', 'custom'])) {
                $month = $start->format('Y-m');
                $stationParams = ['month' => $month];
                $res = $this->fetchApi($endpoint['url'], $stationParams);
            } else {
                $res = $this->fetchApi($endpoint['url'], $params);
            }

            $results[$key] = $res;

            if (!$res['success']) {
                $errors[] = [
                    'project' => $endpoint['name'],
                    'message' => $res['message'] ?? 'Unknown error',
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
                'rate' => $rate,
                'station'       => $results['station'],
                'sewing'        => $results['sewing'],
                'printer'       => $results['printer'],
                'constructions' => $results['constructions'],
                'errors'        => $errors,
            ],
        ];
    }

    // ================================================================
    //  جلب API واحد
    // ================================================================
    protected function fetchApi($url, $params)
    {
        try {
            $client = new Client([
                'timeout'         => 15,
                'connect_timeout' => 8,
                'verify'          => false,
            ]);

            $response = $client->get($url, [
                'headers' => [
                    'X-API-Key' => $this->apiKey,
                    'Accept'    => 'application/json',
                ],
                'query' => $params,
            ]);

            $body = $response->getBody()->getContents();
            $data = json_decode($body, true);

            if (!is_array($data)) {
                return [
                    'success' => false,
                    'message' => 'Invalid JSON response',
                    'data'    => null,
                ];
            }

            return $data;

        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'data'    => null,
            ];
        }
    }

    // ================================================================
    //  بناء المعاملات حسب النوع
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

    // ================================================================
    //  تحديد الفترة
    // ================================================================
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