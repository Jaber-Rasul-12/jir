<?php namespace Finance\Finance\Controllers;

use Backend\Classes\Controller;
use BackendMenu;
use Finance\Finance\Models\Invoice;
use Finance\Finance\Models\Month;
use Finance\Finance\Models\Year;
use Flash;
use Carbon\Carbon;
use Finance\Finance\Models\ModelType;
use Jacob\Logbook\ReportWidgets\LogBookModelChanges;
use Db;

class Invoices extends Controller
{
    public $implement = [
        'Backend\Behaviors\ListController',
        'Backend\Behaviors\FormController',
        \Backend\Behaviors\RelationController::class,
    ];

    public $listConfig = 'config_list.yaml';
    public $formConfig = 'config_form.yaml';

    public $requiredPermissions = [
        'invoices'
    ];

    public $relationConfig = 'relation_config.yaml';

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Finance.Finance', 'finance_menu', 'invoices');
        $this->addCss('/plugins/finance/finance/assets/css/style_button.css', 'finance.finance');
    }

    public function formGetRedirectUrl($context = null, $model = null)
    {
        $url = post('url');
        if (($url == 'create') && !empty($url)) {
            return "finance/finance/invoices/create";
        } else if (($url == 'preview') && !empty($url)) {
            return "finance/finance/invoices/$url/$model->id";
        } else {
            if ((post("close") == 1) && !empty(post("close"))) {
                return "finance/finance/invoices";
            } else {
                return "finance/finance/invoices/update/$model->id";
            }
        }
    }

    public function logchanges()
    {
        $this->pageTitle = trans('finance.finance::lang.plugin.log_changes_finance');

        $widget = new LogBookModelChanges($this, [
            'limitPerPage' => 20
        ]);

        $this->vars['logbookWidget'] = $widget;
    }

    public function onDailyFundMovement()
    {
        return [
            '#Lists' => $this->makePartial('daily_fund_movement', $this->buildStatistics()),
            '#Filter-listFilter' => ' ',
        ];
    }

    /**
     * AJAX: فلترة الإحصائيات
     */
    public function onFilterStats()
    {
        $filters = [
            'period_type' => post('period_type', 'all'), // all | monthly | yearly | custom
            'year_id'     => post('year_id'),
            'month_id'    => post('month_id'),
            'date_from'   => post('date_from'),
            'date_to'     => post('date_to'),
            'type_id'     => post('type_id'),
            'currency'    => post('currency'),
        ];

        $stats = $this->buildStatistics($filters);

        return [
            '#stats-container' => $this->makePartial('statistics_full', $stats),
        ];
    }

    /**
     * AJAX: تحميل الأشهر عند تغيير السنة
     */
    public function onGetFilterMonths()
    {
        $yearId = post('year_id');
        $months = $yearId ? Month::where('year_id', $yearId)->get() : [];

        return [
            '#month-filter-select' => $this->makePartial('filter_months', [
                'months'            => $months,
                'selected_month_id' => post('selected_month_id'),
            ]),
        ];
    }

    /**
     * بناء الإحصائيات مع دعم الفلاتر
     */
    protected function buildStatistics($filters = [])
    {
        $filters = array_merge([
            'period_type' => 'all',
            'year_id'     => null,
            'month_id'    => null,
            'date_from'   => null,
            'date_to'     => null,
            'type_id'     => null,
            'currency'    => null,
        ], $filters);

        $now         = Carbon::now();
        $currentYear = $now->year;

        // ============ Helper: تطبيق الفلاتر الكاملة (فترة + نوع + عملة) ============
        $applyInvoiceFilters = function ($query, $alias = 'finance_finance_invoices') use ($filters) {
            if ($filters['period_type'] === 'monthly') {
                if (!empty($filters['year_id']))  $query->where("$alias.year_id",  $filters['year_id']);
                if (!empty($filters['month_id'])) $query->where("$alias.month_id", $filters['month_id']);
            } elseif ($filters['period_type'] === 'yearly') {
                if (!empty($filters['year_id']))  $query->where("$alias.year_id",  $filters['year_id']);
            } elseif ($filters['period_type'] === 'custom') {
                if (!empty($filters['date_from'])) $query->whereDate("$alias.created_at", '>=', $filters['date_from']);
                if (!empty($filters['date_to']))   $query->whereDate("$alias.created_at", '<=', $filters['date_to']);
            }
            if (!empty($filters['type_id']))  $query->where("$alias.type_id",  $filters['type_id']);
            if (!empty($filters['currency'])) $query->where("$alias.currency", $filters['currency']);
            return $query;
        };

        // ============ Helper: تطبيق فقط فلاتر النوع والعملة (بدون فترة) ============
        $applyTypeCurrencyFilters = function ($query, $alias = 'finance_finance_invoices') use ($filters) {
            if (!empty($filters['type_id']))  $query->where("$alias.type_id",  $filters['type_id']);
            if (!empty($filters['currency'])) $query->where("$alias.currency", $filters['currency']);
            return $query;
        };

        // ============ Helper: تطبيق الفلاتر على Eloquent model ============
        $applyModelFilters = function ($query) use ($filters) {
            if ($filters['period_type'] === 'monthly') {
                if (!empty($filters['year_id']))  $query->where('year_id',  $filters['year_id']);
                if (!empty($filters['month_id'])) $query->where('month_id', $filters['month_id']);
            } elseif ($filters['period_type'] === 'yearly') {
                if (!empty($filters['year_id']))  $query->where('year_id',  $filters['year_id']);
            } elseif ($filters['period_type'] === 'custom') {
                if (!empty($filters['date_from'])) $query->whereDate('created_at', '>=', $filters['date_from']);
                if (!empty($filters['date_to']))   $query->whereDate('created_at', '<=', $filters['date_to']);
            }
            if (!empty($filters['type_id'])) $query->where('type_id', $filters['type_id']);
            if (!empty($filters['currency'])) $query->where('currency', $filters['currency']);
            return $query;
        };

        // ============ 1. إحصائيات عامة حسب العملة ============
        $generalQuery = Db::table('finance_finance_invoices')
            ->selectRaw("
                currency,
                COUNT(*) as total_count,
                SUM(amount) as total_amount,
                SUM(CASE WHEN type = 'payment' THEN amount ELSE 0 END) as total_payment,
                SUM(CASE WHEN type = 'receipt' THEN amount ELSE 0 END) as total_receipt,
                SUM(CASE WHEN type = 'payment' THEN 1 ELSE 0 END) as payment_count,
                SUM(CASE WHEN type = 'receipt' THEN 1 ELSE 0 END) as receipt_count
            ")
            ->groupBy('currency');
        $applyInvoiceFilters($generalQuery);
        $general = $generalQuery->get()->keyBy('currency');

        $zero = (object) [
            'total_count' => 0, 'total_amount' => 0,
            'total_payment' => 0, 'total_receipt' => 0,
            'payment_count' => 0, 'receipt_count' => 0,
        ];
        $dollar = $general->get('dollar', $zero);
        $syrian = $general->get('syrian', $zero);

        // ============ 2. إحصائيات هذا الشهر ============
        $monthlyQuery = Db::table('finance_finance_invoices')
            ->join('finance_finance_months', 'finance_finance_invoices.month_id', '=', 'finance_finance_months.id')
            ->where('finance_finance_months.id', $now->month)
            ->selectRaw("
                currency,
                SUM(CASE WHEN type = 'payment' THEN amount ELSE 0 END) as total_payment,
                SUM(CASE WHEN type = 'receipt' THEN amount ELSE 0 END) as total_receipt
            ")
            ->groupBy('currency');
        $applyTypeCurrencyFilters($monthlyQuery);
        $monthly = $monthlyQuery->get()->keyBy('currency');

        $mZero = (object) ['total_payment' => 0, 'total_receipt' => 0];
        $monthDollar = $monthly->get('dollar', $mZero);
        $monthSyrian = $monthly->get('syrian', $mZero);

        // ============ 3. إحصائيات هذه السنة ============
        $yearlyQuery = Db::table('finance_finance_invoices')
            ->join('finance_finance_years', 'finance_finance_invoices.year_id', '=', 'finance_finance_years.id')
            ->where('finance_finance_years.id', $currentYear)
            ->selectRaw("
                currency,
                SUM(CASE WHEN type = 'payment' THEN amount ELSE 0 END) as total_payment,
                SUM(CASE WHEN type = 'receipt' THEN amount ELSE 0 END) as total_receipt
            ")
            ->groupBy('currency');
        $applyTypeCurrencyFilters($yearlyQuery);
        $yearly = $yearlyQuery->get()->keyBy('currency');

        $yearDollar = $yearly->get('dollar', $mZero);
        $yearSyrian = $yearly->get('syrian', $mZero);

        // ============ 4. إحصائيات حسب model_type + العملة ============
        $modelTypeQuery = Db::table('finance_finance_types')
            ->leftJoin('finance_finance_invoices', function ($join) use ($filters) {
                $join->on('finance_finance_invoices.type_id', '=', 'finance_finance_types.id');

                if ($filters['period_type'] === 'monthly') {
                    if (!empty($filters['year_id']))  $join->where('finance_finance_invoices.year_id',  $filters['year_id']);
                    if (!empty($filters['month_id'])) $join->where('finance_finance_invoices.month_id', $filters['month_id']);
                } elseif ($filters['period_type'] === 'yearly') {
                    if (!empty($filters['year_id']))  $join->where('finance_finance_invoices.year_id',  $filters['year_id']);
                } elseif ($filters['period_type'] === 'custom') {
                    if (!empty($filters['date_from'])) $join->whereDate('finance_finance_invoices.created_at', '>=', $filters['date_from']);
                    if (!empty($filters['date_to']))   $join->whereDate('finance_finance_invoices.created_at', '<=', $filters['date_to']);
                }
                if (!empty($filters['currency'])) $join->where('finance_finance_invoices.currency', '=', $filters['currency']);
            })
            ->selectRaw("
                MIN(finance_finance_types.id) as id,
                finance_finance_types.name,
                finance_finance_invoices.currency,
                COUNT(finance_finance_invoices.id) as total_count,
                COALESCE(SUM(CASE WHEN finance_finance_invoices.type = 'payment' THEN finance_finance_invoices.amount ELSE 0 END), 0) as total_payment,
                COALESCE(SUM(CASE WHEN finance_finance_invoices.type = 'receipt' THEN finance_finance_invoices.amount ELSE 0 END), 0) as total_receipt
            ")
            ->groupBy('finance_finance_types.name', 'finance_finance_invoices.currency');

        if (!empty($filters['type_id'])) {
            $modelTypeQuery->where('finance_finance_types.id', $filters['type_id']);
        }

        $modelTypeStats = $modelTypeQuery->orderBy('finance_finance_types.name')->get();

        $modelTypeGrouped = [];
        foreach ($modelTypeStats as $stat) {
            $key = $stat->name;
            if (!isset($modelTypeGrouped[$key])) {
                $modelTypeGrouped[$key] = [
                    'id'                      => $stat->id,
                    'name'                    => $stat->name,
                    'dollar_payment'          => 0,
                    'dollar_receipt'          => 0,
                    'syrian_payment'          => 0,
                    'syrian_receipt'          => 0,
                    'dollar_count'            => 0,
                    'syrian_count'            => 0,
                    'dollar_budget'           => 0,
                    'syrian_budget'           => 0,
                    'dollar_budget_remaining' => 0,
                    'syrian_budget_remaining' => 0,
                ];
            }

            if ($stat->currency === 'dollar') {
                $modelTypeGrouped[$key]['dollar_payment'] = (float) $stat->total_payment;
                $modelTypeGrouped[$key]['dollar_receipt'] = (float) $stat->total_receipt;
                $modelTypeGrouped[$key]['dollar_count']   = (int) $stat->total_count;
            } elseif ($stat->currency === 'syrian') {
                $modelTypeGrouped[$key]['syrian_payment'] = (float) $stat->total_payment;
                $modelTypeGrouped[$key]['syrian_receipt'] = (float) $stat->total_receipt;
                $modelTypeGrouped[$key]['syrian_count']   = (int) $stat->total_count;
            }
        }

        // ============ 4-b. إحصائيات الميزانيات ============
        $budgetQuery = Db::table('finance_finance_budgets')
            ->join('finance_finance_types', 'finance_finance_budgets.type_id', '=', 'finance_finance_types.id')
            ->selectRaw("
                finance_finance_types.name,
                finance_finance_budgets.currency,
                COALESCE(SUM(finance_finance_budgets.amount), 0) as total_budget
            ")
            ->groupBy('finance_finance_types.name', 'finance_finance_budgets.currency');

        if (!empty($filters['type_id']))  $budgetQuery->where('finance_finance_budgets.type_id', $filters['type_id']);
        if (!empty($filters['currency'])) $budgetQuery->where('finance_finance_budgets.currency', $filters['currency']);

        $budgetGrouped = [];
        foreach ($budgetQuery->get() as $b) {
            if (!isset($budgetGrouped[$b->name])) {
                $budgetGrouped[$b->name] = ['dollar_budget' => 0, 'syrian_budget' => 0];
            }
            if ($b->currency === 'dollar')       $budgetGrouped[$b->name]['dollar_budget'] = (float) $b->total_budget;
            elseif ($b->currency === 'syrian')   $budgetGrouped[$b->name]['syrian_budget'] = (float) $b->total_budget;
        }

        foreach ($modelTypeGrouped as &$item) {
            $b = $budgetGrouped[$item['name']] ?? ['dollar_budget' => 0, 'syrian_budget' => 0];
            $item['dollar_budget'] = $b['dollar_budget'];
            $item['syrian_budget'] = $b['syrian_budget'];
            $item['dollar_budget_remaining'] = $b['dollar_budget'] - $item['dollar_payment'];
            $item['syrian_budget_remaining'] = $b['syrian_budget'] - $item['syrian_payment'];
        }
        unset($item);

        $modelTypeGrouped = array_values($modelTypeGrouped);

        // ترتيب مخصص
        $customOrder = [
            'Benzinxaneya Jîndar' => 1,
            'Çapxaneya Jîndar'    => 2,
            'terzixane'           => 3,
        ];
        usort($modelTypeGrouped, function ($a, $b) use ($customOrder) {
            $aOrder = $customOrder[$a['name']] ?? 999;
            $bOrder = $customOrder[$b['name']] ?? 999;
            if ($aOrder !== $bOrder) return $aOrder <=> $bOrder;
            return $a['name'] <=> $b['name'];
        });

        // ============ 5. التوزيع الشهري ============
        $monthlyDistQuery = Db::table('finance_finance_invoices')
            ->join('finance_finance_months', 'finance_finance_invoices.month_id', '=', 'finance_finance_months.id')
            ->selectRaw("
                finance_finance_months.id as month_id,
                finance_finance_months.name as month_name,
                finance_finance_invoices.currency,
                SUM(CASE WHEN finance_finance_invoices.type = 'payment' THEN finance_finance_invoices.amount ELSE 0 END) as payment,
                SUM(CASE WHEN finance_finance_invoices.type = 'receipt' THEN finance_finance_invoices.amount ELSE 0 END) as receipt
            ")
            ->groupBy('finance_finance_months.id', 'finance_finance_months.name', 'finance_finance_invoices.currency');
        $applyInvoiceFilters($monthlyDistQuery);
        $monthlyStats = $monthlyDistQuery->orderBy('finance_finance_months.id')->get();

        $months   = $monthlyStats->pluck('month_name', 'month_id')->unique()->values()->toArray();
        $monthIds = $monthlyStats->pluck('month_id')->unique()->sort()->values()->toArray();

        $dollarMonthlyPayments = $dollarMonthlyReceipts = $syrianMonthlyPayments = $syrianMonthlyReceipts = [];
        foreach ($monthIds as $mid) {
            $dRow = $monthlyStats->firstWhere(fn($r) => $r->month_id == $mid && $r->currency === 'dollar');
            $sRow = $monthlyStats->firstWhere(fn($r) => $r->month_id == $mid && $r->currency === 'syrian');
            $dollarMonthlyPayments[] = $dRow ? (float) $dRow->payment : 0;
            $dollarMonthlyReceipts[] = $dRow ? (float) $dRow->receipt : 0;
            $syrianMonthlyPayments[] = $sRow ? (float) $sRow->payment : 0;
            $syrianMonthlyReceipts[] = $sRow ? (float) $sRow->receipt : 0;
        }

        // ============ 6. أعلى المعاملات ============
        $topDollar = $applyModelFilters(Invoice::where('currency', 'dollar')->orderBy('amount', 'desc'))->take(5)->get();
        $topSyrian = $applyModelFilters(Invoice::where('currency', 'syrian')->orderBy('amount', 'desc'))->take(5)->get();

        // ============ 7. آخر المعاملات ============
        $recentQuery = $applyModelFilters(Invoice::orderBy('created_at', 'desc'));
        $recentInvoices = $recentQuery->take(10)->get();

        // ============ 8. مجموع الميزانيات ============
        $totalDollarBudget = $totalSyrianBudget = 0;
        foreach ($modelTypeGrouped as $item) {
            $totalDollarBudget += $item['dollar_budget'];
            $totalSyrianBudget += $item['syrian_budget'];
        }

        // ============ 9. الشهر الفعّال ============
        $activeMonth = Db::table('finance_finance_months')->where('status', true)->first();

        $activeMonthStats   = [];
        $activeMonthName    = null;
        $activeMonthDollar  = (object) ['total_payment' => 0, 'total_receipt' => 0];
        $activeMonthSyrian  = (object) ['total_payment' => 0, 'total_receipt' => 0];

        if ($activeMonth) {
            $activeMonthName = $activeMonth->name;

            $activeQuery = Db::table('finance_finance_types')
                ->leftJoin('finance_finance_invoices', function ($join) use ($activeMonth) {
                    $join->on('finance_finance_invoices.type_id', '=', 'finance_finance_types.id')
                         ->where('finance_finance_invoices.month_id', '=', $activeMonth->id);
                })
                ->selectRaw("
                    MIN(finance_finance_types.id) as id,
                    finance_finance_types.name,
                    finance_finance_invoices.currency,
                    COALESCE(SUM(CASE WHEN finance_finance_invoices.type = 'payment' THEN finance_finance_invoices.amount ELSE 0 END), 0) as total_payment,
                    COALESCE(SUM(CASE WHEN finance_finance_invoices.type = 'receipt' THEN finance_finance_invoices.amount ELSE 0 END), 0) as total_receipt
                ")
                ->groupBy('finance_finance_types.name', 'finance_finance_invoices.currency');

            if (!empty($filters['type_id']))  $activeQuery->where('finance_finance_types.id', $filters['type_id']);
            if (!empty($filters['currency'])) $activeQuery->where('finance_finance_invoices.currency', $filters['currency']);

            $activeGrouped = [];
            foreach ($activeQuery->orderBy('finance_finance_types.name')->get() as $row) {
                $key = $row->name;
                if (!isset($activeGrouped[$key])) {
                    $activeGrouped[$key] = [
                        'id'             => $row->id,
                        'name'           => $row->name,
                        'dollar_payment' => 0,
                        'dollar_receipt' => 0,
                        'syrian_payment' => 0,
                        'syrian_receipt' => 0,
                    ];
                }
                if ($row->currency === 'dollar') {
                    $activeGrouped[$key]['dollar_payment'] = (float) $row->total_payment;
                    $activeGrouped[$key]['dollar_receipt'] = (float) $row->total_receipt;
                } elseif ($row->currency === 'syrian') {
                    $activeGrouped[$key]['syrian_payment'] = (float) $row->total_payment;
                    $activeGrouped[$key]['syrian_receipt'] = (float) $row->total_receipt;
                }
            }

            $activeMonthStats = array_values($activeGrouped);

            foreach ($activeMonthStats as $row) {
                $activeMonthDollar->total_payment += $row['dollar_payment'];
                $activeMonthDollar->total_receipt += $row['dollar_receipt'];
                $activeMonthSyrian->total_payment += $row['syrian_payment'];
                $activeMonthSyrian->total_receipt += $row['syrian_receipt'];
            }
        }

        return [
            // عام
            'dollar'        => $dollar,
            'syrian'        => $syrian,
            'totalAmount'   => $dollar->total_amount + $syrian->total_amount,
            'totalPayments' => $dollar->total_payment + $syrian->total_payment,
            'totalReceipts' => $dollar->total_receipt + $syrian->total_receipt,
            'paymentCount'  => $dollar->payment_count + $syrian->payment_count,
            'receiptCount'  => $dollar->receipt_count + $syrian->receipt_count,
            'balance'       => ($dollar->total_receipt + $syrian->total_receipt) - ($dollar->total_payment + $syrian->total_payment),

            // شهري / سنوي
            'monthDollar'   => $monthDollar,
            'monthSyrian'   => $monthSyrian,
            'yearDollar'    => $yearDollar,
            'yearSyrian'    => $yearSyrian,

            // model_type
            'modelTypeStats' => $modelTypeGrouped,

            // ميزانيات
            'totalDollarBudget' => $totalDollarBudget,
            'totalSyrianBudget' => $totalSyrianBudget,

            // الشهر الفعّال
            'activeMonthName'   => $activeMonthName,
            'activeMonthStats'  => $activeMonthStats,
            'activeMonthDollar' => $activeMonthDollar,
            'activeMonthSyrian' => $activeMonthSyrian,

            // chart
            'months'                 => $months,
            'dollarMonthlyPayments'  => $dollarMonthlyPayments,
            'dollarMonthlyReceipts'  => $dollarMonthlyReceipts,
            'syrianMonthlyPayments'  => $syrianMonthlyPayments,
            'syrianMonthlyReceipts'  => $syrianMonthlyReceipts,

            // top / recent
            'topDollar'      => $topDollar,
            'topSyrian'      => $topSyrian,
            'recentInvoices' => $recentInvoices,

            'currentYear'    => $currentYear,

            // فلترة
            'filters'        => $filters,
            'yearOptions'    => Year::get(),
            'typeOptions'    => ModelType::get(),
            'monthOptions'   => !empty($filters['year_id'])
                ? Month::where('year_id', $filters['year_id'])->get()
                : [],
        ];
    }

    public function reports()
    {
        $this->pageTitle = trans('finance.finance::lang.plugin.print_tables');
        $this->vars['yearsOptions'] = Year::get();
    }

    public function onGetMonths()
    {
        $yearId = post('year_id');
        $months = Month::where('year_id', $yearId)->get();

        return [
            '#monthSelect' => $this->makePartial('monthoptions', ['months' => $months]),
        ];
    }

    public function onFilterReports()
    {
        $year_id  = post('year_id');
        $month_id = post('month_id');
        $currency = post('currency');

        if (empty($year_id) || empty($month_id) || empty($currency)) {
            Flash::error('تحديد السنة والشهر والعملة مطلوبين');
            return;
        }

        $query = Invoice::with(['model_type', 'month', 'year']);
        $invoices = $query->where('year_id', $year_id)
                          ->where('month_id', $month_id)
                          ->where('currency', $currency)
                          ->get();

        $this->vars['invoices'] = $invoices;

        $statistics = [
            'total_invoices' => $invoices->count(),
            'total_payments' => 0,
            'total_receipts' => 0,
            'balance'        => 0,
            'model_types'    => []
        ];

        $groupedByModelType = [];

        foreach ($invoices as $invoice) {
            $typeName = $invoice->model_type->name ?? 'غير محدد';
            $typeId   = $invoice->model_type->id   ?? 0;
            $type     = $invoice->type;
            $amount   = (float) $invoice->amount;

            if ($type == 'payment') {
                $statistics['total_payments'] += $amount;
            } elseif ($type == 'receipt') {
                $statistics['total_receipts'] += $amount;
            }

            $key = $typeId . '_' . $typeName;
            if (!isset($groupedByModelType[$key])) {
                $groupedByModelType[$key] = [
                    'id'    => $typeId,
                    'name'  => $typeName,
                    'type'  => $type,
                    'count' => 0,
                    'total' => 0
                ];
            }
            $groupedByModelType[$key]['count']++;
            $groupedByModelType[$key]['total'] += $amount;
        }

        $statistics['model_types'] = array_values($groupedByModelType);

        usort($statistics['model_types'], function ($a, $b) {
            if ($a['type'] == $b['type']) {
                return $a['name'] <=> $b['name'];
            }
            return $a['type'] == 'payment' ? -1 : 1;
        });

        $statistics['balance'] = $statistics['total_receipts'] - $statistics['total_payments'];

        $this->vars['statistics'] = $statistics;

        return [
            '#body_table'           => $this->makePartial('table', ['invoices' => $invoices, 'currency' => $currency == 'dollar' ? '$' : 'ل.س']),
            '#statistics-container' => $this->makePartial('statistics', ['statistics' => $statistics, 'currency' => $currency == 'dollar' ? '$' : 'ل.س']),
        ];
    }
}