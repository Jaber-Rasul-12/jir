<?php namespace Finance\Finance\Controllers;

use Backend\Classes\Controller;
use BackendMenu;
use Carbon\Carbon;

// ✅ نماذج Finance (قسم Jir الداخلي — ليس API)
use Finance\Finance\Models\Invoice;
use Finance\Finance\Models\Center;
use Finance\Finance\Models\ModelType;

class GeneralReports extends Controller
{
    /**
     * API Key الموحد (للمشاريع الخارجية فقط)
     */
    protected $apiKey = 'jaber_jindar_12122121';

        public $requiredPermissions = [
        'general-reports' 
    ];

    /**
     * المشاريع — بعضها API وبعضها داخلي
     */
    protected $endpoints = [
        'station' => [
            'type'     => 'api',
            'url'      => 'https://station.jindar.net/api/monthly-finance',
            'name'     => 'محطة الوقود',
            'currency' => 'SYP',
        ],
        'sewing' => [
            'type'     => 'api',
            'url'      => 'https://sewing.jindar.net/api/sewing-report',
            'name'     => 'الخياطة',
            'currency' => 'USD',
        ],
        'printer' => [
            'type'     => 'api',
            'url'      => 'http://printer.jindar.net/api/printer-report',
            'name'     => 'الطباعة',
            'currency' => 'USD',
        ],
        'constructions' => [
            'type'     => 'api',
            'url'      => 'https://constructions.jindar.net/api/construction-report',
            'name'     => 'الإنشاءات',
            'currency' => 'USD',
        ],

        // ✅ قسم داخلي — شركة Jir (يُقرأ من قاعدة البيانات مباشرة)
        'jir' => [
            'type'     => 'local',
            'name'     => 'شركة Jir',
            'currency' => 'USD',
        ],
    ];

    /**
     * إعدادات قسم شركة Jir
     */
    protected $jirConfig = [
        // اسم المركز في جدول finance_finance_centers
        'center_name' => 'شركة jir',

        // اسم بند الرواتب في جدول ModelType
        'salary_type_name' => 'رواتب الشركة',

        // اسم بند المصروف في جدول ModelType
        'expense_type_name' => 'مصروف الشركة',
    ];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Finance.Finance', 'finance_menu', 'general-reports');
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
    //  اختبار الاتصالات
    // ================================================================
    public function onTestConnections()
    {
        $results = [];
        $testMonth = date('Y-m');

        foreach ($this->endpoints as $key => $endpoint) {
            $start = microtime(true);

            // ✅ قسم داخلي (Jir) — اختبار DB
            if (($endpoint['type'] ?? 'api') === 'local') {
                $results[$key] = $this->testJirConnection($endpoint, $start);
                continue;
            }

            // اختبار API خارجي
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

    /**
     * اختبار اتصال شركة Jir (داخلي — DB)
     */
    protected function testJirConnection($endpoint, $startTime)
    {
        try {
            $center = $this->findJirCenter();

            if (!$center) {
                return [
                    'name'             => $endpoint['name'],
                    'url'              => 'DB Local — Center "' . $this->jirConfig['center_name'] . '"',
                    'status'           => 'error',
                    'http_code'        => null,
                    'response_time_ms' => round((microtime(true) - $startTime) * 1000),
                    'message'          => '❌ لم يتم العثور على مركز "' . $this->jirConfig['center_name'] . '" في جدول finance_finance_centers',
                ];
            }

            // البحث عن بندي الرواتب والمصروف
            $salaryType  = $this->findModelTypeByName($this->jirConfig['salary_type_name']);
            $expenseType = $this->findModelTypeByName($this->jirConfig['expense_type_name']);

            $countSalary  = 0;
            $countExpense = 0;

            if ($salaryType) {
                $countSalary = Invoice::where('center_id', $center->id)
                    ->where('type', 'payment')
                    ->where('type_id', $salaryType->id)
                    ->count();
            }
            if ($expenseType) {
                $countExpense = Invoice::where('center_id', $center->id)
                    ->where('type', 'payment')
                    ->where('type_id', $expenseType->id)
                    ->count();
            }

            $missing = [];
            if (!$salaryType)  $missing[] = 'بند "' . $this->jirConfig['salary_type_name'] . '"';
            if (!$expenseType) $missing[] = 'بند "' . $this->jirConfig['expense_type_name'] . '"';

            $msg = '✅ المركز موجود (id=' . $center->id . ')';
            $msg .= ' | رواتب: ' . $countSalary . ' فاتورة';
            $msg .= ' | مصروف: ' . $countExpense . ' فاتورة';
            if ($missing) {
                $msg .= ' | ⚠️ مفقود: ' . implode(' + ', $missing);
            }

            return [
                'name'             => $endpoint['name'],
                'url'              => 'DB Local — Center "' . $center->name . '" (id=' . $center->id . ')',
                'status'           => $missing ? 'error' : 'ok',
                'http_code'        => null,
                'response_time_ms' => round((microtime(true) - $startTime) * 1000),
                'message'          => $msg,
            ];

        } catch (\Throwable $e) {
            return [
                'name'             => $endpoint['name'],
                'url'              => 'DB Local',
                'status'           => 'error',
                'http_code'        => null,
                'response_time_ms' => round((microtime(true) - $startTime) * 1000),
                'message'          => 'خطأ DB: ' . $e->getMessage(),
            ];
        }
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
                    // ✅ Jir: قراءة من قاعدة البيانات
                    if (($endpoint['type'] ?? 'api') === 'local') {
                        $res = $this->fetchJirData($start, $end);
                    }
                    elseif ($key === 'station' && in_array($type, ['daily', 'custom'])) {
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
                    'jir'           => $results['jir']           ?? null,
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
    //  جلب بيانات شركة Jir (داخلي — من جدول Invoices)
    // ================================================================
    protected function fetchJirData($start, $end)
    {
        try {
            // 1) العثور على مركز شركة Jir
            $center = $this->findJirCenter();
            if (!$center) {
                return [
                    'success' => false,
                    'message' => 'لم يتم العثور على مركز "' . $this->jirConfig['center_name'] . '" في جدول Centers',
                    'data'    => null,
                ];
            }

            // 2) العثور على بندي الرواتب والمصروف
            $salaryType  = $this->findModelTypeByName($this->jirConfig['salary_type_name']);
            $expenseType = $this->findModelTypeByName($this->jirConfig['expense_type_name']);

            if (!$salaryType && !$expenseType) {
                return [
                    'success' => false,
                    'message' => 'لم يتم العثور على بندي "' . $this->jirConfig['salary_type_name'] .
                                 '" و "' . $this->jirConfig['expense_type_name'] . '" في جدول ModelTypes',
                    'data'    => null,
                ];
            }

            $typeIds = array_filter([
                $salaryType  ? $salaryType->id  : null,
                $expenseType ? $expenseType->id : null,
            ]);

            // 3) جلب فواتير الدفع (المصاريف) للمركز خلال الفترة
            $invoices = Invoice::where('center_id', $center->id)
                ->where('type', 'payment')
                ->whereIn('type_id', $typeIds)
                ->whereBetween('created_at', [$start, $end])
                ->with(['model_type'])
                ->orderBy('created_at', 'desc')
                ->get();

            // 4) تصنيف: رواتب vs مصروف
            $salariesTotal = 0.0;
            $expensesTotal = 0.0;
            $salaries = [];
            $expenses = [];

            foreach ($invoices as $inv) {
                // العملة: كل شيء USD — لا يوجد SYP
                $amount = (float) $inv->amount;

                $mtName   = $inv->model_type ? (string) $inv->model_type->name : '';
                $isSalary = $salaryType && $inv->type_id == $salaryType->id;
                $isExpense = $expenseType && $inv->type_id == $expenseType->id;

                $dateStr = $inv->created_at ? $inv->created_at->format('Y-m-d') : '';

                if ($isSalary) {
                    $salariesTotal += $amount;
                    $salaries[] = [
                        'employee'   => $inv->payment_to ?: 'غير محدد',
                        'salary'     => round($amount, 2),
                        'date'       => $dateStr,
                        'note'       => $inv->disbursement_statement ?: '',
                        'model_type' => $mtName,
                    ];
                } elseif ($isExpense) {
                    $expensesTotal += $amount;
                    $expenses[] = [
                        'name'       => $inv->disbursement_statement ?: $mtName,
                        'amount'     => round($amount, 2),
                        'date'       => $dateStr,
                        'note'       => $inv->payment_to ?: '',
                        'model_type' => $mtName,
                    ];
                }
            }

            return [
                'success' => true,
                'data' => [
                    'summary' => [
                        'total_salaries' => round($salariesTotal, 2),
                        'total_expenses' => round($expensesTotal, 2),
                        'total'          => round($salariesTotal + $expensesTotal, 2),
                    ],
                    'salaries'  => $salaries,
                    'expenses'  => $expenses,
                    'center'    => $center->name,
                    'center_id' => $center->id,
                    'count'     => $invoices->count(),
                ],
            ];

        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'خطأ في جلب بيانات شركة Jir: ' . $e->getMessage(),
                'data'    => null,
            ];
        }
    }

    /**
     * البحث عن مركز شركة Jir (اسم مطابق أو LIKE)
     */
    protected function findJirCenter()
    {
        $name = $this->jirConfig['center_name'];

        // أولاً: مطابقة تامة
        $center = Center::where('name', $name)->first();
        if ($center) return $center;

        // ثانياً: مطابقة جزئية (LIKE)
        $center = Center::where('name', 'like', '%' . $name . '%')->first();
        if ($center) return $center;

        // ثالثاً: بحث عن "jir" بشكل عام
        $center = Center::where('name', 'like', '%jir%')
            ->orWhere('name', 'like', '%Jir%')
            ->orWhere('name', 'like', '%JIR%')
            ->first();

        return $center;
    }

    /**
     * البحث عن ModelType بالاسم
     */
    protected function findModelTypeByName($name)
    {
        if (!$name) return null;

        $mt = ModelType::where('name', $name)->first();
        if ($mt) return $mt;

        // LIKE كـ fallback
        return ModelType::where('name', 'like', '%' . $name . '%')->first();
    }

    // ================================================================
    //  جلب API واحد — cURL أولاً ثم Guzzle
    // ================================================================
    protected function fetchApi($url, $params)
    {
        $fullUrl = $url . '?' . http_build_query($params);

        if (function_exists('curl_init')) {
            return $this->curlFetch($fullUrl);
        }
        if (class_exists('\GuzzleHttp\Client')) {
            return $this->guzzleFetch($url, $params);
        }

        return [
            'success' => false,
            'message' => 'لا يوجد cURL ولا Guzzle',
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

        if (!is_array($data)) {
            $preview = trim(strip_tags(substr($body, 0, 300)));
            return [
                'success'    => false,
                'message'    => 'استجابة غير JSON (HTTP ' . $statusCode . ') — ' . $preview,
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