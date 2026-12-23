<?php namespace Car\Car\Models;

use Model;
// use Winter\Storm\Database\Builder;
// use BackendAuth;
/**
 * Model
 */
use Jacob\Logbook\Traits\LogChanges;
class Rent extends Model
{
    use \Winter\Storm\Database\Traits\Validation;
    
  
    use LogChanges;

  public $logBookModelName = 'car.car::lang.plugin.rent';

  public static function changeLogBookDisplayColumn($column)
  {
    return 'car.car::lang.model.rent.' . $column;
  }
    /**
     * @var string The database table used by the model.
     */
    public $table = 'car_car_rents';

    /**
     * @var array Validation rules
     */
    public $rules = [
      // 'customer_owner_id' => 'required|integer|exists:car_car_customers,id',
      // 'customer_tenant_id' => 'required|integer|exists:car_car_customers,id',
      //   'car_id' => 'required|integer|exists:car_car_cars,id',
        // 'customer_bail_id' => 'required|integer|exists:car_car_customers,id',
        'start_date' => 'required|date|before:end_date',
        'end_date' => 'required|date|after:start_date',
        'watch_price' => 'required|numeric|min:0',
        'rent_allowance' => 'required|numeric|min:0',
        'additional_rent_amount' => 'required|numeric|min:0',
        'insurance_number' => 'required|string|max:255',
        'the_second_team_paid_for_any_damage' => 'required|numeric|min:0',
        'name_first_witness' => 'required|string|max:255',
        'name_second_witness' => 'required|string|max:255',
    ];


        public $belongsTo = [
        'car' => ['Car\Car\Models\Car', 'key' => 'car_id'],
        'customer_owner' => ['Car\Car\Models\Customer', 'key' => 'customer_owner_id'],
        'customer_tenant' => ['Car\Car\Models\Customer', 'key' => 'customer_tenant_id'],
        'customer_bail' => ['Car\Car\Models\Customer', 'key' => 'customer_bail_id'],
    ];

        public $attachMany = [
        'photos' => 'System\Models\File'
    ];

  
    
    /**
     * @var array Attribute names to encode and decode using JSON.
     */
    public $jsonable = [];



public function getContractHtml()
{
    $owner = $this->customer_owner;
    $tenant = $this->customer_tenant;
    $car = $this->car;
    $bail = $this->customer_bail;

    $formatDate = function ($dateValue, $format = 'Y-m-d H:i') {
        if (empty($dateValue)) return '...........................';
        try {
            if ($dateValue instanceof \DateTime) return $dateValue->format($format);
            return \Carbon\Carbon::parse($dateValue)->format($format);
        } catch (\Exception $e) {
            return '...........................';
        }
    };

    $ownerName    = $owner ? $owner->full_name : '...........................';
    $ownerId      = $owner ? $owner->id_number : '...........................';
    $ownerAddress = $owner ? $owner->address : '...........................';
    $ownerPhone   = $owner ? $owner->phone : '...........................';

    $tenantName        = $tenant ? $tenant->full_name : '...........................';
    $tenantId          = $tenant ? $tenant->id_number : '...........................';
    $tenantAddress     = $tenant ? $tenant->address : '...........................';
    $tenantPhone       = $tenant ? $tenant->phone : '...........................';
    $tenantLicense     = $tenant ? $tenant->driving_license : '...........................';
    $tenantLicenseType = $tenant ? ($tenant->type_of_drivers_license == 'private' ? 'خاصة' : 'عامة') : '...........................';
    $tenantLicenseDate = $tenant ? $formatDate($tenant->date_of_drivers_license, 'Y-m-d') : '...........................';
    $tenantLicenseExpiry = $tenant ? $formatDate($tenant->valid_for_the_end, 'Y-m-d') : '...........................';

    $carLicensePlate = $car ? $car->license_plate_number : '...........................';
    $carType         = $car ? $car->type : '...........................';
    $carBrand        = $car && $car->brand ? $car->brand->name : '...........................';
    $carModel        = $car && $car->model ? $car->model->name : '...........................';
    $carYear         = $car ? $formatDate($car->year_of_manufacturing_date, 'Y') : '...........................';
    $carChassis      = $car ? $car->chassis_number : '...........................';
    $carFuel         = $car ? trans('car.car::lang.model.car.' . $car->fuel_type) : '...........................';

    $startDate        = $formatDate($this->start_date, 'Y-m-d H:i');
    $endDate          = $formatDate($this->end_date, 'Y-m-d H:i');
    $rentDuration     = $this->watch_price ?? 0;
    $rentPrice        = $this->watch_price ?? 0;
    $rentAllowance    = $this->rent_allowance ?? 0;
    $additionalRent   = $this->additional_rent_amount ?? 0;
    $insuranceNumber  = $this->insurance_number ?? '...........................';
    $damagePaid       = $this->the_second_team_paid_for_any_damage ?? 0;
    $bailName         = $bail ? $bail->full_name : '...........................';
    $bailId           = $bail ? $bail->id_number : '...........................';
    $witness1         = $this->name_first_witness ?? '...........................';
    $witness2         = $this->name_second_witness ?? '...........................';
    $today            = now()->format('Y-m-d');
    $imageUrl         = e(\Backend\Models\BrandSetting::getFavicon());

    $html = <<<HTML
<div class="contract-wrapper" dir="rtl" style="font-family:'Tahoma','Arial',sans-serif; max-width:1100px; margin:0 auto; background:#fff; padding:20px; border-radius:10px; box-shadow:0 6px 20px rgba(0,0,0,0.12); position:relative; overflow:hidden;">

    <img src="{$imageUrl}" class="contract-background-image"
         style="position:absolute; top:50%; left:50%; transform:translate(-50%,-50%);
                width:55%; opacity:0.05; z-index:0; pointer-events:none;" alt="">

    <div style="position:relative; z-index:1;">

        <!-- رأس العقد -->
        <div style="display:flex; justify-content:space-between; align-items:center;
                    border-bottom:3px double #2c3e50; padding-bottom:6px; margin-bottom:10px;">
            <div style="font-size:17px; font-weight:bold; color:#2c3e50;">عقد استئجار سيارة</div>
            <div style="font-size:11px; color:#7f8c8d;">رقم العقد: {$this->id} &nbsp;|&nbsp; التاريخ: {$today}</div>
        </div>

        <!-- بيانات الفريقين في صف واحد -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:10px;">

            <div style="background:#f0f4f8; padding:8px 12px; border-radius:6px; border-right:4px solid #2980b9;">
                <h3 style="margin:0 0 4px 0; color:#2980b9; font-size:13px;">الفريق الأول (المؤجر)</h3>
                <div style="font-size:11.5px; line-height:1.6;">
                    <div><strong>الاسم:</strong> {$ownerName}</div>
                    <div><strong>الهوية:</strong> {$ownerId} &nbsp;|&nbsp; <strong>الهاتف:</strong> {$ownerPhone}</div>
                    <div><strong>العنوان:</strong> {$ownerAddress}</div>
                </div>
            </div>

            <div style="background:#f0f4f8; padding:8px 12px; border-radius:6px; border-right:4px solid #27ae60;">
                <h3 style="margin:0 0 4px 0; color:#27ae60; font-size:13px;">الفريق الثاني (المستأجر)</h3>
                <div style="font-size:11.5px; line-height:1.6;">
                    <div><strong>الاسم:</strong> {$tenantName}</div>
                    <div><strong>الهوية:</strong> {$tenantId} &nbsp;|&nbsp; <strong>الهاتف:</strong> {$tenantPhone}</div>
                    <div><strong>العنوان:</strong> {$tenantAddress}</div>
                    <div><strong>إجازة السوق:</strong> {$tenantLicense} ({$tenantLicenseType}) — صالحة لغاية: {$tenantLicenseExpiry}</div>
                </div>
            </div>

        </div>

        <!-- المقدمة -->
        <div style="margin-bottom:8px; padding:6px 10px; background:#fdfaf0; border:1px solid #f1c40f; border-radius:6px; font-size:11.5px; line-height:1.7; text-align:justify;">
            <strong style="color:#8e44ad;">مقدمة:</strong>
            لما كان الفريق الأول يملك السيارة المبينة أوصافها ويرغب بتأجيرها للاستعمال ضمن الجمهورية العربية السورية،
            ولما كان الفريق الثاني يرغب باستئجارها، فقد اتفق الفريقان وهما بكامل الأهلية على ما يلي:
        </div>

        <!-- المادة 1: وصف السيارة -->
        <div style="margin-bottom:8px;">
            <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 1: وصف السيارة</h3>
            <div style="display:grid; grid-template-columns:repeat(3,1fr); gap:3px 15px; background:#fcfcfc; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.6;">
                <span><strong>اللوحة:</strong> {$carLicensePlate}</span>
                <span><strong>الفئة:</strong> {$carType}</span>
                <span><strong>الماركة:</strong> {$carBrand}</span>
                <span><strong>الموديل:</strong> {$carModel}</span>
                <span><strong>سنة الصنع:</strong> {$carYear}</span>
                <span><strong>رقم الهيكل:</strong> {$carChassis}</span>
                <span><strong>نوع الوقود:</strong> {$carFuel}</span>
                <span><strong>رقم المحرك:</strong> ...............</span>
                <span><strong>اللون:</strong> ...............</span>
            </div>
        </div>

        <!-- المادة 2 + 3 في صف واحد -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:8px;">

            <div>
                <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 2: مدة الإيجار</h3>
                <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                    <div><strong>من:</strong> {$startDate}</div>
                    <div><strong>إلى:</strong> {$endDate}</div>
                    <div><strong>المدة:</strong> {$rentDuration} ساعة/يوم/شهر</div>
                </div>
            </div>

            <div>
                <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 3: بدل الإيجار</h3>
                <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                    <div>بدل الإيجار: <strong style="color:#c0392b;">{$rentPrice} $</strong> عن كل (ساعة/يوم/شهر).</div>
                    <div>التأخير: <strong style="color:#c0392b;">{$additionalRent} $</strong> عن كل ساعة/يوم تأخير.</div>
                </div>
            </div>

        </div>

        <!-- المادة 4: التسليم -->
        <div style="margin-bottom:8px;">
            <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 4: التسليم والاستلام</h3>
            <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7; text-align:justify;">
                <strong>أ-</strong> يقر الفريق الثاني باستلام السيارة بحالة جيدة وسليمة، وعاينها المعاينة التامة النافية للجهالة، وأسقط حقه في ادعاء خلاف ذلك.
                <strong>ب-</strong> يلتزم بإعادتها بنفس الحالة ما عدا الاستهلاك العادي.
            </div>
        </div>

        <!-- المادة 5: التزامات المستأجر -->
        <div style="margin-bottom:8px;">
            <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 5: التزامات المستأجر</h3>
            <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                <ol style="padding-right:18px; margin:0;">
                    <li>قيادة السيارة بنفسه وعدم إعارتها للغير أو استخدامها لغير الغرض المخصص لها.</li>
                    <li>دفع أي غرامة أو رسم أو تعويض ناجم عن استخدام السيارة أثناء مدة الإيجار.</li>
                    <li>تحمل المسؤولية المدنية والجزائية عن السيارة طيلة مدة الإيجار.</li>
                    <li>تحمل كافة مخالفات السير التي تقع بعد استلام السيارة.</li>
                    <li>إبلاغ الفريق الأول فوراً بأي حادث وتنظيم محضر ضبط شرطة المرور.</li>
                    <li>إعادة السيارة مع كافة ملحقاتها ووثائقها في نهاية المدة.</li>
                </ol>
            </div>
        </div>

        <!-- المادة 6: التزامات المؤجر -->
        <div style="margin-bottom:8px;">
            <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 6: التزامات المؤجر</h3>
            <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                <ul style="padding-right:18px; margin:0;">
                    <li>تسليم السيارة بحالة فنية سليمة مع كافة الوثائق والملحقات.</li>
                    <li>عدم مطالبة الفريق الثاني بأي مبالغ إضافية غير المتفق عليها.</li>
                
                </ul>
            </div>
        </div>



        <!-- المادة 9 + 10 في صف واحد -->
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:8px; margin-bottom:8px;">

            <div>
                <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 9: حالات الفسخ</h3>
                <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                    <ul style="padding-right:18px; margin:0;">
                        <li>استعمال السيارة في غير الغرض المخصص لها أو بما ينافي الآداب العامة.</li>
                        <li>تأجيرها من الباطن أو إعارتها للغير دون موافقة خطية.</li>
                        <li>عدم سداد بدل الإيجار في المواعيد المحددة.</li>
                        <li>وقوع حادث جسيم يؤدي إلى تلف كلي أو جزئي للسيارة.</li>
                    </ul>
                </div>
            </div>

            <div>
                <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 10: النزاعات</h3>
                <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                    <div>كل نزاع ينشأ بخصوص تفسير أو تنفيذ هذا العقد يكون الفصل فيه من اختصاص محاكم  سوريا.</div>
                </div>
            </div>

        </div>

        <!-- المادة 11: أحكام عامة -->
        <div style="margin-bottom:8px;">
            <h3 style="color:#2c3e50; border-bottom:1.5px solid #3498db; padding-bottom:2px; margin:0 0 5px 0; font-size:13px;">المادة 11: أحكام عامة</h3>
            <div style="background:#f9f9f9; padding:8px 12px; border-radius:6px; font-size:11.5px; line-height:1.7;">
                <ol style="padding-right:18px; margin:0;">
                    <li>تعتبر مقدمة هذا العقد جزءاً لا يتجزأ منه.</li>
                    <li>حُرر هذا العقد من نسختين أصليتين بيد كل فريق نسخة.</li>
                    <li>أي تعديل لا يكون نافذاً إلا إذا كان خطياً وموقّعاً من الطرفين.</li>
                </ol>
            </div>
        </div>

 

        <!-- التوقيعات -->
        <div style="border-top:2px solid #2c3e50; padding-top:10px; margin-top:6px;">
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px; font-size:11.5px;">
                <div>
                    <div style="font-weight:bold; color:#2980b9; margin-bottom:4px;">الفريق الأول (المؤجر)</div>
                    <div><strong>الاسم:</strong> {$ownerName}</div>
                    <div><strong>التوقيع:</strong> ........................</div>
                    <div><strong>الختم:</strong> ........................</div>
                </div>
                <div>
                    <div style="font-weight:bold; color:#27ae60; margin-bottom:4px;">الفريق الثاني (المستأجر)</div>
                    <div><strong>الاسم:</strong> {$tenantName}</div>
                    <div><strong>التوقيع:</strong> ........................</div>
                    <div><strong>الختم:</strong> ........................</div>
                </div>
            </div>
            
            <div style="text-align:left; margin-top:6px; font-size:11.5px; color:#7f8c8d;">
                <strong>حُرر في:</strong> ................ &nbsp;&nbsp; <strong>بتاريخ:</strong> {$today}
            </div>
        </div>

    </div>
</div>
HTML;

    return $html;
}
}
