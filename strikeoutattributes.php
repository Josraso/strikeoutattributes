<?php
/**
 * Strike Out Attributes Module
 *
 * @author    josra
 * @copyright Copyright (c) 2024
 * @license   Academic Free License (AFL 3.0)
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/StrikeoutattributesUpdater.php';

class StrikeOutAttributes extends Module
{
    public function __construct()
    {
        $this->name = 'strikeoutattributes';
        $this->tab = 'front_office_features';
        $this->version = '1.0.1';
        $this->author = 'josra';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = [
            'min' => '1.7.0.0',
            'max' => '9.99.99'
        ];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Strike Out Attributes');
        $this->description = $this->l('Tacha tallas y colores no disponibles en la página de producto');

        $this->confirmUninstall = $this->l('¿Estás seguro de que quieres desinstalar este módulo?');
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('displayHeader')
            && $this->registerHook('displayFooterProduct')
            && $this->getUpdater()->registerHooks()
            && Configuration::updateValue('STRIKEOUT_ENABLE_SIZE', 1)
            && Configuration::updateValue('STRIKEOUT_ENABLE_COLOR', 1)
            && Configuration::updateValue('STRIKEOUT_LINE_COLOR', '#ff0000')
            && Configuration::updateValue('STRIKEOUT_ALLOW_CLICK', 0)
            && Configuration::updateValue('STRIKEOUT_SHOW_POPUP', 1)
            && Configuration::updateValue('STRIKEOUT_POPUP_TEXT', 'Esta opción no está disponible');
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_TS');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_INFO');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_SU');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_LT');

        return Configuration::deleteByName('STRIKEOUT_ENABLE_SIZE')
            && Configuration::deleteByName('STRIKEOUT_ENABLE_COLOR')
            && Configuration::deleteByName('STRIKEOUT_LINE_COLOR')
            && Configuration::deleteByName('STRIKEOUT_ALLOW_CLICK')
            && Configuration::deleteByName('STRIKEOUT_SHOW_POPUP')
            && Configuration::deleteByName('STRIKEOUT_POPUP_TEXT')
            && parent::uninstall();
    }

    public function getUpdater()
    {
        return new StrikeoutattributesUpdater($this);
    }

    /** Aviso periódico al servidor de actualizaciones (solo en el back-office) */
    public function hookActionAdminControllerSetMedia($params)
    {
        $this->getUpdater()->maybePing();
    }

    /** PS 8.1+: la versión nueva aparece en Gestor de módulos > Actualizaciones */
    public function hookActionListModules($params)
    {
        return $this->getUpdater()->getNativeModuleList();
    }

    /**
     * URL completa de la configuración. En PS 9 el POST solo funciona por la ruta
     * Symfony; en 1.7 y 8 una URL relativa da 404.
     */
    protected function getModuleUrl()
    {
        if (version_compare(_PS_VERSION_, '9.0.0', '>=')) {
            return $this->context->link->getAdminLink('AdminModules', true, [
                'route' => 'admin_module_configure_action',
                'module_name' => $this->name,
            ]);
        }

        return Tools::getShopDomainSsl(true) . __PS_BASE_URI__ . basename(_PS_ADMIN_DIR_)
            . '/index.php?controller=AdminModules&configure=' . $this->name;
    }

    public function getContent()
    {
        $updater = $this->getUpdater();
        $output = $updater->processRequest();

        if (Tools::isSubmit('submitStrikeOutAttributes')) {
            Configuration::updateValue('STRIKEOUT_ENABLE_SIZE', (int)Tools::getValue('STRIKEOUT_ENABLE_SIZE'));
            Configuration::updateValue('STRIKEOUT_ENABLE_COLOR', (int)Tools::getValue('STRIKEOUT_ENABLE_COLOR'));
            Configuration::updateValue('STRIKEOUT_LINE_COLOR', Tools::getValue('STRIKEOUT_LINE_COLOR'));
            Configuration::updateValue('STRIKEOUT_ALLOW_CLICK', (int)Tools::getValue('STRIKEOUT_ALLOW_CLICK'));
            Configuration::updateValue('STRIKEOUT_SHOW_POPUP', (int)Tools::getValue('STRIKEOUT_SHOW_POPUP'));
            Configuration::updateValue('STRIKEOUT_POPUP_TEXT', Tools::getValue('STRIKEOUT_POPUP_TEXT'));

            $output .= $this->displayConfirmation($this->l('Configuración actualizada correctamente'));
        }

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();
        $form = $this->displayForm();

        return !empty($info['update_available'])
            ? $output . $panel . $form
            : $output . $form . $panel;
    }

    public function displayForm()
    {
        $fields_form = [
            'form' => [
                'legend' => [
                    'title' => $this->l('Configuración'),
                    'icon' => 'icon-cogs'
                ],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Tachar tallas no disponibles'),
                        'name' => 'STRIKEOUT_ENABLE_SIZE',
                        'desc' => $this->l('Tacha las tallas que no tienen stock en el color seleccionado'),
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => 1,
                                'label' => $this->l('Sí')
                            ],
                            [
                                'id' => 'active_off',
                                'value' => 0,
                                'label' => $this->l('No')
                            ]
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Tachar colores no disponibles'),
                        'name' => 'STRIKEOUT_ENABLE_COLOR',
                        'desc' => $this->l('Tacha los colores que no tienen stock en ninguna talla'),
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => 1,
                                'label' => $this->l('Sí')
                            ],
                            [
                                'id' => 'active_off',
                                'value' => 0,
                                'label' => $this->l('No')
                            ]
                        ],
                    ],
                    [
                        'type' => 'color',
                        'label' => $this->l('Color de la línea'),
                        'name' => 'STRIKEOUT_LINE_COLOR',
                        'desc' => $this->l('Selecciona el color de la línea de tachado'),
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Permitir clic en elementos tachados'),
                        'name' => 'STRIKEOUT_ALLOW_CLICK',
                        'desc' => $this->l('Si está desactivado, los elementos tachados no serán clicables'),
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => 1,
                                'label' => $this->l('Sí')
                            ],
                            [
                                'id' => 'active_off',
                                'value' => 0,
                                'label' => $this->l('No')
                            ]
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Mostrar popup informativo'),
                        'name' => 'STRIKEOUT_SHOW_POPUP',
                        'desc' => $this->l('Muestra un mensaje al pasar el ratón sobre elementos tachados'),
                        'is_bool' => true,
                        'values' => [
                            [
                                'id' => 'active_on',
                                'value' => 1,
                                'label' => $this->l('Sí')
                            ],
                            [
                                'id' => 'active_off',
                                'value' => 0,
                                'label' => $this->l('No')
                            ]
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Texto del popup'),
                        'name' => 'STRIKEOUT_POPUP_TEXT',
                        'desc' => $this->l('Texto que se mostrará en el popup'),
                        'lang' => false,
                    ],
                ],
                'submit' => [
                    'title' => $this->l('Guardar'),
                    'class' => 'btn btn-default pull-right'
                ]
            ],
        ];

        $helper = new HelperForm();
        $helper->show_toolbar = false;
        $helper->table = $this->table;
        $helper->module = $this;
        $helper->default_form_language = (int)Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int)Configuration::get('PS_BO_ALLOW_EMPLOYEE_FORM_LANG');
        $helper->identifier = $this->identifier;
        $helper->submit_action = 'submitStrikeOutAttributes';
        $helper->currentIndex = $this->getModuleUrl();
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->tpl_vars = [
            'fields_value' => [
                'STRIKEOUT_ENABLE_SIZE' => Configuration::get('STRIKEOUT_ENABLE_SIZE'),
                'STRIKEOUT_ENABLE_COLOR' => Configuration::get('STRIKEOUT_ENABLE_COLOR'),
                'STRIKEOUT_LINE_COLOR' => Configuration::get('STRIKEOUT_LINE_COLOR'),
                'STRIKEOUT_ALLOW_CLICK' => Configuration::get('STRIKEOUT_ALLOW_CLICK'),
                'STRIKEOUT_SHOW_POPUP' => Configuration::get('STRIKEOUT_SHOW_POPUP'),
                'STRIKEOUT_POPUP_TEXT' => Configuration::get('STRIKEOUT_POPUP_TEXT'),
            ],
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function hookDisplayHeader()
    {
        // Solo cargamos en páginas de producto
        if ($this->context->controller->php_self !== 'product') {
            return;
        }

        $this->context->controller->registerStylesheet(
            'strikeoutattributes-css',
            'modules/' . $this->name . '/views/css/front.css',
            ['media' => 'all', 'priority' => 150]
        );

        $this->context->controller->registerJavascript(
            'strikeoutattributes-js',
            'modules/' . $this->name . '/views/js/front.js',
            ['position' => 'bottom', 'priority' => 150]
        );

        // Pasamos la configuración al JavaScript
        Media::addJsDef([
            'strikeoutConfig' => [
                'enableSize' => (bool)Configuration::get('STRIKEOUT_ENABLE_SIZE'),
                'enableColor' => (bool)Configuration::get('STRIKEOUT_ENABLE_COLOR'),
                'lineColor' => Configuration::get('STRIKEOUT_LINE_COLOR'),
                'allowClick' => (bool)Configuration::get('STRIKEOUT_ALLOW_CLICK'),
                'showPopup' => (bool)Configuration::get('STRIKEOUT_SHOW_POPUP'),
                'popupText' => Configuration::get('STRIKEOUT_POPUP_TEXT'),
            ]
        ]);
    }

    public function hookDisplayFooterProduct()
    {
        // Hook alternativo por si el theme no carga bien displayHeader
        return '';
    }
}
