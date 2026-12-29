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
        $this->version = '1.1.0';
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
            && $this->saveMissingSettings();
    }

    public function uninstall()
    {
        $this->getUpdater()->notifyUninstall();
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_TS');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_INFO');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_SU');
        Configuration::deleteByName('STRIKEOUTATTRIBUTES_UPD_LT');

        foreach (array_keys($this->getDefaults()) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    /** Ajustes del módulo con su valor por defecto */
    protected function getDefaults()
    {
        return [
            'STRIKEOUT_ENABLE_SIZE' => 1,
            'STRIKEOUT_ENABLE_COLOR' => 1,
            'STRIKEOUT_LINE_COLOR' => '#ff0000',
            'STRIKEOUT_ALLOW_CLICK' => 0,
            'STRIKEOUT_SHOW_POPUP' => 1,
            'STRIKEOUT_POPUP_TEXT' => 'Esta opción no está disponible',
            'STRIKEOUT_COLOR_IMAGE' => 0,
            'STRIKEOUT_IMAGE_TYPE' => '',
            'STRIKEOUT_IMAGE_SIZE' => 50,
        ];
    }

    /** Ajustes guardados, completados con los valores por defecto */
    protected function getSettings()
    {
        $settings = [];
        foreach ($this->getDefaults() as $key => $default) {
            $value = Configuration::get($key);
            $settings[$key] = $value === false ? $default : $value;
        }

        return $settings;
    }

    /** Guarda los ajustes que falten sin tocar los que ya existen (instalación y actualización) */
    public function saveMissingSettings()
    {
        $ok = true;
        foreach ($this->getDefaults() as $key => $default) {
            if (Configuration::get($key) === false) {
                $ok = Configuration::updateValue($key, $default) && $ok;
            }
        }

        return $ok;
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
            $output .= $this->saveSettings();
        }

        if (!Configuration::get('PS_DISP_UNAVAILABLE_ATTR')) {
            $output .= $this->displayWarning($this->l('PrestaShop está ocultando los atributos agotados, así que no hay nada que tachar. Activa «Mostrar atributos no disponibles en la página del producto» en Parámetros de la tienda > Configuración de productos.'));
        }

        $info = $updater->getInfo();
        $panel = $updater->renderPanel();
        $form = $this->displayForm();

        return !empty($info['update_available'])
            ? $output . $panel . $form
            : $output . $form . $panel;
    }

    /** Valida y guarda el formulario. Devuelve el mensaje para mostrar */
    protected function saveSettings()
    {
        $color = trim((string) Tools::getValue('STRIKEOUT_LINE_COLOR'));
        $size = (int) Tools::getValue('STRIKEOUT_IMAGE_SIZE');
        $errors = [];
        if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color)) {
            $errors[] = $this->l('El color de la línea no es válido: tiene que ser del tipo #ff0000.');
        }
        if ($size < 16 || $size > 300) {
            $errors[] = $this->l('El tamaño de la foto tiene que estar entre 16 y 300 píxeles.');
        }
        if ($errors) {
            return $this->displayError(implode('<br>', $errors) . '<br>' . $this->l('No se ha guardado ningún cambio.'));
        }

        foreach (['STRIKEOUT_ENABLE_SIZE', 'STRIKEOUT_ENABLE_COLOR', 'STRIKEOUT_ALLOW_CLICK', 'STRIKEOUT_SHOW_POPUP', 'STRIKEOUT_COLOR_IMAGE'] as $key) {
            Configuration::updateValue($key, (int) Tools::getValue($key));
        }
        Configuration::updateValue('STRIKEOUT_LINE_COLOR', $color);
        Configuration::updateValue('STRIKEOUT_POPUP_TEXT', strip_tags((string) Tools::getValue('STRIKEOUT_POPUP_TEXT')));
        Configuration::updateValue('STRIKEOUT_IMAGE_TYPE', (string) Tools::getValue('STRIKEOUT_IMAGE_TYPE'));
        Configuration::updateValue('STRIKEOUT_IMAGE_SIZE', $size);

        return $this->displayConfirmation($this->l('Configuración actualizada correctamente'));
    }

    /** Tipo de imagen elegido o, si no hay o ya no existe, el más pequeño de los de producto */
    protected function getImageTypeName()
    {
        $chosen = (string) Configuration::get('STRIKEOUT_IMAGE_TYPE');
        $smallest = null;
        foreach (ImageType::getImagesTypes('products') as $type) {
            if ($type['name'] === $chosen) {
                return $chosen;
            }
            if ($smallest === null || (int) $type['width'] < (int) $smallest['width']) {
                $smallest = $type;
            }
        }

        return $smallest !== null ? $smallest['name'] : null;
    }

    public function displayForm()
    {
        $imageTypes = [];
        foreach (ImageType::getImagesTypes('products') as $type) {
            $imageTypes[] = [
                'id' => $type['name'],
                'name' => $type['name'] . ' (' . (int) $type['width'] . ' x ' . (int) $type['height'] . ')',
            ];
        }
        $settings = $this->getSettings();
        $settings['STRIKEOUT_IMAGE_TYPE'] = $this->getImageTypeName();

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
                        'desc' => $this->l('Tacha las tallas (y otros atributos que no sean color) sin stock en el color seleccionado'),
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
                    [
                        'type' => 'switch',
                        'label' => $this->l('Mostrar la foto en lugar del color'),
                        'name' => 'STRIKEOUT_COLOR_IMAGE',
                        'desc' => $this->l('En vez del cuadrado de color sale la foto asignada a las combinaciones de ese color. Si un color no tiene foto asignada, se queda como está. No se aplica si el color se elige en un desplegable.'),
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
                        'type' => 'select',
                        'label' => $this->l('Imagen que se carga'),
                        'name' => 'STRIKEOUT_IMAGE_TYPE',
                        'desc' => $this->l('Tipo de imagen de producto. Elige uno igual o algo mayor que el tamaño de abajo para que se vea nítida.'),
                        'options' => [
                            'query' => $imageTypes,
                            'id' => 'id',
                            'name' => 'name',
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Tamaño de la foto'),
                        'name' => 'STRIKEOUT_IMAGE_SIZE',
                        'desc' => $this->l('Lado del cuadrado, entre 16 y 300 píxeles'),
                        'suffix' => 'px',
                        'class' => 'fixed-width-sm',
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
            'fields_value' => $settings,
            'languages' => $this->context->controller->getLanguages(),
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm([$fields_form]);
    }

    public function hookDisplayHeader()
    {
        // Solo cargamos en páginas de producto
        if (!isset($this->context->controller->php_self) || $this->context->controller->php_self !== 'product') {
            return;
        }

        $settings = $this->getSettings();
        $data = $this->getProductData((bool) $settings['STRIKEOUT_COLOR_IMAGE']);
        if (!$data) {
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
                'enableSize' => (bool) $settings['STRIKEOUT_ENABLE_SIZE'],
                'enableColor' => (bool) $settings['STRIKEOUT_ENABLE_COLOR'],
                'lineColor' => $settings['STRIKEOUT_LINE_COLOR'],
                'allowClick' => (bool) $settings['STRIKEOUT_ALLOW_CLICK'],
                'showPopup' => (bool) $settings['STRIKEOUT_SHOW_POPUP'],
                'popupText' => $settings['STRIKEOUT_POPUP_TEXT'],
                'imageSize' => (int) $settings['STRIKEOUT_IMAGE_SIZE'],
                'product' => $data,
            ]
        ]);
    }

    /**
     * Combinaciones del producto que se está viendo, con su disponibilidad real,
     * y la foto de cada color si se pide. Vacío si no tiene combinaciones.
     */
    protected function getProductData($withImages)
    {
        $idLang = (int) $this->context->language->id;
        $product = method_exists($this->context->controller, 'getProduct') ? $this->context->controller->getProduct() : null;
        if (!Validate::isLoadedObject($product)) {
            $product = new Product((int) Tools::getValue('id_product'), false, $idLang);
        }
        if (!Validate::isLoadedObject($product)) {
            return [];
        }
        $rows = $product->getAttributesGroups($idLang);
        if (!$rows) {
            return [];
        }

        // Sin gestión de stock, o si se admiten pedidos sin stock, todo se puede comprar
        $alwaysAvailable = !Configuration::get('PS_STOCK_MANAGEMENT')
            || Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock((int) $product->id));

        $groups = [];
        $combinations = [];
        $colorNames = [];
        foreach ($rows as $row) {
            $idGroup = (int) $row['id_attribute_group'];
            $idCombination = (int) $row['id_product_attribute'];
            if (!isset($groups[$idGroup])) {
                $groups[$idGroup] = ['id' => $idGroup, 'color' => $this->isColorGroup($row)];
            }
            if (!isset($combinations[$idCombination])) {
                $combinations[$idCombination] = [
                    'available' => $alwaysAvailable || (int) $row['quantity'] > 0,
                    'attributes' => [],
                ];
            }
            $combinations[$idCombination]['attributes'][$idGroup] = (int) $row['id_attribute'];
            if ($groups[$idGroup]['color']) {
                $colorNames[(int) $row['id_attribute']] = $row['attribute_name'];
            }
        }

        return [
            'id' => (int) $product->id,
            'groups' => array_values($groups),
            'combinations' => array_values($combinations),
            'images' => $withImages ? $this->getColorImages($product, $combinations, $colorNames) : [],
        ];
    }

    /** Grupo de tipo color, o llamado color aunque se muestre con botones */
    protected function isColorGroup(array $row)
    {
        if (!empty($row['is_color_group'])) {
            return true;
        }
        foreach (['color', 'colour', 'couleur', 'farbe'] as $name) {
            if (stripos($row['group_name'], $name) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Foto de cada color. Si un color tiene varias, se prefiere la que comparte con
     * menos colores (una foto general asignada a todo no sirve para distinguirlos).
     */
    protected function getColorImages($product, array $combinations, array $colorNames)
    {
        $idLang = (int) $this->context->language->id;
        $assigned = $product->getCombinationImages($idLang);
        if (!$assigned || !$colorNames) {
            return [];
        }

        $byColor = [];
        $usedBy = [];
        foreach ($combinations as $idCombination => $combination) {
            if (empty($assigned[$idCombination])) {
                continue;
            }
            foreach ($combination['attributes'] as $idAttribute) {
                if (!isset($colorNames[$idAttribute])) {
                    continue;
                }
                foreach ($assigned[$idCombination] as $image) {
                    $idImage = (int) $image['id_image'];
                    $byColor[$idAttribute][$idImage] = $idImage;
                    $usedBy[$idImage][$idAttribute] = true;
                }
            }
        }

        $rewrite = is_array($product->link_rewrite)
            ? (isset($product->link_rewrite[$idLang]) ? $product->link_rewrite[$idLang] : reset($product->link_rewrite))
            : $product->link_rewrite;
        $type = $this->getImageTypeName();
        $images = [];
        foreach ($byColor as $idAttribute => $ids) {
            $best = 0;
            foreach ($ids as $idImage) {
                if ($best === 0 || count($usedBy[$idImage]) < count($usedBy[$best])) {
                    $best = $idImage;
                }
            }
            $images[] = [
                'id' => (int) $idAttribute,
                'name' => $colorNames[$idAttribute],
                'url' => $this->context->link->getImageLink($rewrite, (string) $best, $type),
            ];
        }

        return $images;
    }

    public function hookDisplayFooterProduct()
    {
        // Hook alternativo por si el theme no carga bien displayHeader
        return '';
    }
}
