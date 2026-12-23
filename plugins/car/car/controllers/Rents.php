<?php namespace Car\Car\Controllers;

use Backend\Classes\Controller;
use BackendMenu;
use Car\Car\Models\Rent;

class Rents extends Controller
{
    public $implement = [        'Backend\Behaviors\ListController',        'Backend\Behaviors\FormController' , \Backend\Behaviors\RelationController::class,    ];
    
    public $listConfig = 'config_list.yaml';
    public $formConfig = 'config_form.yaml';

    public $relationConfig = 'relation_config.yaml';

    public $requiredPermissions = [
        'rents' 
    ];

    public function __construct()
    {
        parent::__construct();
        BackendMenu::setContext('Car.Car', 'cars', 'rents');
         $this->addCss('/plugins/car/car/assets/css/style_button.css', 'car.car');

    }


       public function formGetRedirectUrl($context = null, $model = null)
    {
        $url = post('url');


      


                if (($url == 'create') && !empty($url)) {
            return "car/car/rents/create";
        }else if (($url == 'preview') && !empty($url)) {
            return "car/car/rents/$url/$model->id";
        }else {
            if ((post("close") == 1) && !empty(post("close"))) {
                return "car/car/rents";
            } else {
                return "car/car/rents/update/$model->id";
            }
        }
    }

    public function printall()
    {
        // جلب كل العقود مع العلاقات (لتجنب N+1 queries)
        $rents = Rent::with([
            'car',
            'car.brand',
            'car.model',
            'customer_owner',
            'customer_tenant',
            'customer_bail',
        ])->get();

        $this->vars['rents']  = $rents;
        $this->vars['count']  = $rents->count();
        $this->vars['today']  = now()->format('Y-m-d');
    }
}
