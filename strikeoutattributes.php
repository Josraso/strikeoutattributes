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
    /**
     * Versión en el nombre de front-X.js y front-X.css. Al cambiar cualquiera de los dos hay
     * que renombrarlos y subirla: así ni el navegador ni la caché de PrestaShop (CCC) sirven
     * el archivo antiguo con los datos nuevos.
     */
    const ASSETS_VERSION = '1.2.1';

    public function __construct()
    {
        $this->name = 'strikeoutattributes';
        $this->tab = 'front_office_features';
        $this->version = '1.2.1';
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

        $keys = array_merge(array_keys($this->getDefaults()), array_keys($this->getDefaultTexts()), ['STRIKEOUT_POPUP_TEXT']);
        foreach ($keys as $key) {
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
            'STRIKEOUT_COLOR_IMAGE' => 0,
            'STRIKEOUT_IMAGE_TYPE' => '',
            'STRIKEOUT_IMAGE_SIZE' => 50,
            'STRIKEOUT_MODE' => 'strike',
            'STRIKEOUT_ZOOM' => 0,
            'STRIKEOUT_ZOOM_SIZE' => 250,
            'STRIKEOUT_LIST_IMAGE' => 0,
            'STRIKEOUT_LIST_SIZE' => 30,
            'STRIKEOUT_QUICKVIEW' => 1,
            'STRIKEOUT_LOW_STOCK' => 0,
            'STRIKEOUT_WAITLIST' => 0,
        ];
    }

    /** Textos que ve el cliente, por idioma. Los idiomas que no estén aquí empiezan en inglés */
    protected function getDefaultTexts()
    {
        return [
            'STRIKEOUT_TEXT_OUT' => [
                'es' => 'Esta opción no está disponible',
                'en' => 'This option is not available',
                'fr' => 'Cette option n\'est pas disponible',
                'pt' => 'Esta opção não está disponível',
                'it' => 'Questa opzione non è disponibile',
                'de' => 'Diese Option ist nicht verfügbar',
            ],
            'STRIKEOUT_TEXT_LOW' => [
                'es' => 'Últimas unidades',
                'en' => 'Last items in stock',
                'fr' => 'Dernières unités',
                'pt' => 'Últimas unidades',
                'it' => 'Ultimi pezzi disponibili',
                'de' => 'Nur noch wenige verfügbar',
            ],
            'STRIKEOUT_TEXT_NOTIFY' => [
                'es' => 'Avísame cuando haya stock',
                'en' => 'Notify me when available',
                'fr' => 'Prévenez-moi de son retour',
                'pt' => 'Avisem-me quando houver stock',
                'it' => 'Avvisami quando è disponibile',
                'de' => 'Benachrichtigen, wenn verfügbar',
            ],
        ];
    }

    /** Texto guardado para un idioma o, si está vacío, el de serie */
    protected function getText($key, $idLang)
    {
        $text = (string) Configuration::get($key, (int) $idLang);
        if ($text !== '') {
            return $text;
        }
        $defaults = $this->getDefaultTexts()[$key];
        $iso = Language::getIsoById((int) $idLang);
        // Hasta la 1.1.0 había un único texto para todos los idiomas: si se personalizó, se respeta
        $old = $key === 'STRIKEOUT_TEXT_OUT' ? (string) Configuration::get('STRIKEOUT_POPUP_TEXT') : '';
        if ($old !== '' && $old !== $defaults['es']) {
            return $old;
        }

        return isset($defaults[$iso]) ? $defaults[$iso] : $defaults['en'];
    }

    protected function saveTexts(array $texts)
    {
        $ok = true;
        foreach ($texts as $key => $values) {
            $ok = Configuration::updateValue($key, $values) && $ok;
        }

        return $ok;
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

        $texts = [];
        foreach (array_keys($this->getDefaultTexts()) as $key) {
            foreach (Language::getLanguages(false) as $language) {
                $texts[$key][(int) $language['id_lang']] = $this->getText($key, $language['id_lang']);
            }
        }
        $ok = $this->saveTexts($texts) && $ok;
        if ($ok) {
            Configuration::deleteByName('STRIKEOUT_POPUP_TEXT');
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

        if (Configuration::get('STRIKEOUT_WAITLIST') && !Module::isEnabled('ps_waitlist')) {
            $output .= $this->displayWarning($this->l('El enlace «Avísame cuando haya stock» está activado, pero no sale porque el módulo ps_waitlist no está instalado o está desactivado.'));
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
        $values = [];
        $errors = [];

        foreach (['ENABLE_SIZE', 'ENABLE_COLOR', 'ALLOW_CLICK', 'SHOW_POPUP', 'COLOR_IMAGE', 'ZOOM', 'LIST_IMAGE', 'QUICKVIEW', 'WAITLIST'] as $name) {
            $values['STRIKEOUT_' . $name] = (int) (bool) Tools::getValue('STRIKEOUT_' . $name);
        }

        $color = trim((string) Tools::getValue('STRIKEOUT_LINE_COLOR'));
        if (!preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', $color)) {
            $errors[] = $this->l('El color de la línea no es válido: tiene que ser del tipo #ff0000.');
        }
        $values['STRIKEOUT_LINE_COLOR'] = $color;

        $mode = (string) Tools::getValue('STRIKEOUT_MODE');
        $values['STRIKEOUT_MODE'] = in_array($mode, ['strike', 'fade', 'hide'], true) ? $mode : 'strike';
        $values['STRIKEOUT_IMAGE_TYPE'] = (string) Tools::getValue('STRIKEOUT_IMAGE_TYPE');

        $ranges = [
            'STRIKEOUT_IMAGE_SIZE' => [16, 300, $this->l('El tamaño de la foto en la ficha tiene que estar entre 16 y 300 píxeles.')],
            'STRIKEOUT_ZOOM_SIZE' => [100, 800, $this->l('El tamaño de la foto ampliada tiene que estar entre 100 y 800 píxeles.')],
            'STRIKEOUT_LIST_SIZE' => [16, 150, $this->l('El tamaño de la foto en los listados tiene que estar entre 16 y 150 píxeles.')],
            'STRIKEOUT_LOW_STOCK' => [0, 1000, $this->l('El número de «Últimas unidades» tiene que estar entre 0 y 1000.')],
        ];
        foreach ($ranges as $key => $range) {
            $value = trim((string) Tools::getValue($key));
            if (!ctype_digit($value) || (int) $value < $range[0] || (int) $value > $range[1]) {
                $errors[] = $range[2];
            }
            $values[$key] = (int) $value;
        }

        if ($errors) {
            return $this->displayError(implode('<br>', $errors) . '<br>' . $this->l('No se ha guardado ningún cambio.'));
        }

        foreach ($values as $key => $value) {
            Configuration::updateValue($key, $value);
        }
        $texts = [];
        foreach (array_keys($this->getDefaultTexts()) as $key) {
            foreach (Language::getLanguages(false) as $language) {
                $idLang = (int) $language['id_lang'];
                $texts[$key][$idLang] = trim(strip_tags((string) Tools::getValue($key . '_' . $idLang)));
            }
        }
        $this->saveTexts($texts);

        return $this->displayConfirmation($this->l('Configuración actualizada correctamente'));
    }

    /** Nombre del tipo de imagen de producto más pequeño que llega a ese tamaño (o el mayor que haya) */
    protected function getImageTypeFor($pixels)
    {
        $best = null;
        foreach (ImageType::getImagesTypes('products') as $type) {
            if ($best === null) {
                $best = $type;
                continue;
            }
            $width = (int) $type['width'];
            $bestWidth = (int) $best['width'];
            if ($bestWidth < $pixels ? $width > $bestWidth : ($width >= $pixels && $width < $bestWidth)) {
                $best = $type;
            }
        }

        return $best !== null ? $best['name'] : null;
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

    protected function switchField($name, $label, $desc)
    {
        return [
            'type' => 'switch',
            'label' => $label,
            'name' => $name,
            'desc' => $desc,
            'is_bool' => true,
            'values' => [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->l('Sí')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->l('No')],
            ],
        ];
    }

    protected function numberField($name, $label, $desc, $suffix)
    {
        return ['type' => 'text', 'label' => $label, 'name' => $name, 'desc' => $desc, 'suffix' => $suffix, 'class' => 'fixed-width-sm'];
    }

    protected function textField($name, $label)
    {
        return ['type' => 'text', 'label' => $label, 'name' => $name, 'lang' => true, 'desc' => $this->l('Si lo dejas vacío se usa el texto de serie de cada idioma.')];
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

        $languages = $this->context->controller->getLanguages();
        foreach (array_keys($this->getDefaultTexts()) as $key) {
            foreach ($languages as $language) {
                $settings[$key][(int) $language['id_lang']] = $this->getText($key, $language['id_lang']);
            }
        }

        $submit = ['title' => $this->l('Guardar')];
        $forms = [];
        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Atributos agotados'), 'icon' => 'icon-ban'],
            'input' => [
                $this->switchField('STRIKEOUT_ENABLE_SIZE', $this->l('Marcar tallas no disponibles'), $this->l('Marca las tallas (y otros atributos que no sean color) sin stock en el color seleccionado')),
                $this->switchField('STRIKEOUT_ENABLE_COLOR', $this->l('Marcar colores no disponibles'), $this->l('Marca los colores que no tienen stock en ninguna talla')),
                [
                    'type' => 'select',
                    'label' => $this->l('Qué hacer con lo agotado'),
                    'name' => 'STRIKEOUT_MODE',
                    'desc' => $this->l('Si se oculta, lo que el cliente tenga seleccionado sigue a la vista, atenuado.'),
                    'options' => [
                        'query' => [
                            ['id' => 'strike', 'name' => $this->l('Tachar con una línea')],
                            ['id' => 'fade', 'name' => $this->l('Solo atenuar')],
                            ['id' => 'hide', 'name' => $this->l('Ocultar')],
                        ],
                        'id' => 'id',
                        'name' => 'name',
                    ],
                ],
                [
                    'type' => 'color',
                    'label' => $this->l('Color de la línea'),
                    'name' => 'STRIKEOUT_LINE_COLOR',
                    'desc' => $this->l('Selecciona el color de la línea de tachado'),
                ],
                $this->switchField('STRIKEOUT_ALLOW_CLICK', $this->l('Permitir elegir lo agotado'), $this->l('Si está desactivado, los elementos agotados no se pueden seleccionar')),
                $this->switchField('STRIKEOUT_SHOW_POPUP', $this->l('Mostrar aviso'), $this->l('Muestra un mensaje al pasar el ratón o tocar un elemento agotado')),
                $this->textField('STRIKEOUT_TEXT_OUT', $this->l('Texto del aviso')),
                $this->switchField('STRIKEOUT_QUICKVIEW', $this->l('Usar también en la vista rápida'), $this->l('Aplica todo lo de la ficha en la vista rápida de los listados')),
            ],
            'submit' => $submit,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Fotos de los colores'), 'icon' => 'icon-picture-o'],
            'input' => [
                $this->switchField('STRIKEOUT_COLOR_IMAGE', $this->l('Mostrar la foto en lugar del color'), $this->l('En vez del cuadrado de color sale la foto asignada a las combinaciones de ese color. Si un color no tiene foto asignada, se queda como está. No se aplica si el color se elige en un desplegable.')),
                [
                    'type' => 'select',
                    'label' => $this->l('Imagen que se carga'),
                    'name' => 'STRIKEOUT_IMAGE_TYPE',
                    'desc' => $this->l('Tipo de imagen de producto. Elige uno igual o algo mayor que el tamaño de abajo para que se vea nítida.'),
                    'options' => ['query' => $imageTypes, 'id' => 'id', 'name' => 'name'],
                ],
                $this->numberField('STRIKEOUT_IMAGE_SIZE', $this->l('Tamaño de la foto en la ficha'), $this->l('Lado del cuadrado, entre 16 y 300 píxeles'), 'px'),
                $this->switchField('STRIKEOUT_ZOOM', $this->l('Ampliar la foto al pasar el ratón'), $this->l('Al pasar el ratón por un color sale su foto en grande, tanto si se muestra la foto como el color. En móviles no sale.')),
                $this->numberField('STRIKEOUT_ZOOM_SIZE', $this->l('Tamaño de la foto ampliada'), $this->l('Ancho máximo, entre 100 y 800 píxeles'), 'px'),
                $this->switchField('STRIKEOUT_LIST_IMAGE', $this->l('Mostrar las fotos en los listados'), $this->l('Cambia por la foto los colores que salen bajo cada producto en categorías, buscador y destacados. El tema tiene que mostrar ahí los colores.')),
                $this->numberField('STRIKEOUT_LIST_SIZE', $this->l('Tamaño de la foto en los listados'), $this->l('Lado del cuadrado, entre 16 y 150 píxeles'), 'px'),
            ],
            'submit' => $submit,
        ]];
        $forms[] = ['form' => [
            'legend' => ['title' => $this->l('Poco stock y avisos'), 'icon' => 'icon-bell'],
            'input' => [
                $this->numberField('STRIKEOUT_LOW_STOCK', $this->l('Últimas unidades'), $this->l('Marca las tallas a las que les queden estas unidades o menos. Con 0 no se marca nada.'), $this->l('unidades')),
                $this->textField('STRIKEOUT_TEXT_LOW', $this->l('Texto de últimas unidades')),
                $this->switchField('STRIKEOUT_WAITLIST', $this->l('Enlace «Avísame cuando haya stock»'), $this->l('Al tocar una talla agotada sale un enlace para apuntarse. Necesita el módulo ps_waitlist.')),
                $this->textField('STRIKEOUT_TEXT_NOTIFY', $this->l('Texto del enlace')),
            ],
            'submit' => $submit,
        ]];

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
            'languages' => $languages,
            'id_language' => $this->context->language->id,
        ];

        return $helper->generateForm($forms);
    }

    public function hookDisplayHeader()
    {
        $controller = $this->context->controller;
        $settings = $this->getSettings();
        $isProduct = isset($controller->php_self) && $controller->php_self === 'product';
        // Fuera de la ficha solo hace falta para la vista rápida y los listados
        if (!$isProduct && !$settings['STRIKEOUT_QUICKVIEW'] && !$settings['STRIKEOUT_LIST_IMAGE']) {
            return;
        }

        $controller->registerStylesheet(
            'strikeoutattributes-css',
            'modules/' . $this->name . '/views/css/front-' . self::ASSETS_VERSION . '.css',
            ['media' => 'all', 'priority' => 150]
        );

        $controller->registerJavascript(
            'strikeoutattributes-js',
            'modules/' . $this->name . '/views/js/front-' . self::ASSETS_VERSION . '.js',
            ['position' => 'bottom', 'priority' => 150]
        );

        $products = [];
        if ($isProduct) {
            $product = method_exists($controller, 'getProduct') ? $controller->getProduct() : null;
            $data = $this->getProductData($product ? $product : (int) Tools::getValue('id_product'));
            if ($data) {
                $products[] = $data;
            }
        }
        $idLang = (int) $this->context->language->id;

        // Pasamos la configuración al JavaScript
        Media::addJsDef([
            'strikeoutConfig' => [
                'enableSize' => (bool) $settings['STRIKEOUT_ENABLE_SIZE'],
                'enableColor' => (bool) $settings['STRIKEOUT_ENABLE_COLOR'],
                'mode' => $settings['STRIKEOUT_MODE'],
                'lineColor' => $settings['STRIKEOUT_LINE_COLOR'],
                'allowClick' => (bool) $settings['STRIKEOUT_ALLOW_CLICK'],
                'showPopup' => (bool) $settings['STRIKEOUT_SHOW_POPUP'],
                'colorImage' => (bool) $settings['STRIKEOUT_COLOR_IMAGE'],
                'imageSize' => (int) $settings['STRIKEOUT_IMAGE_SIZE'],
                'zoom' => (bool) $settings['STRIKEOUT_ZOOM'],
                'zoomSize' => (int) $settings['STRIKEOUT_ZOOM_SIZE'],
                'listImage' => (bool) $settings['STRIKEOUT_LIST_IMAGE'],
                'listSize' => (int) $settings['STRIKEOUT_LIST_SIZE'],
                'quickview' => (bool) $settings['STRIKEOUT_QUICKVIEW'],
                'texts' => [
                    'out' => $this->getText('STRIKEOUT_TEXT_OUT', $idLang),
                    'low' => $this->getText('STRIKEOUT_TEXT_LOW', $idLang),
                    'notify' => $this->getText('STRIKEOUT_TEXT_NOTIFY', $idLang),
                ],
                'dataUrl' => $this->context->link->getModuleLink($this->name, 'data'),
                'products' => $products,
            ]
        ]);
    }

    /**
     * Combinaciones de un producto con su disponibilidad real y las fotos de sus colores.
     * Vacío si no tiene combinaciones. No se envían cantidades, solo si hay o queda poco.
     *
     * @param Product|int $product
     */
    public function getProductData($product)
    {
        $idLang = (int) $this->context->language->id;
        if (!is_object($product)) {
            $product = new Product((int) $product, false, $idLang);
        }
        if (!Validate::isLoadedObject($product)) {
            return [];
        }
        $rows = $product->getAttributesGroups($idLang);
        if (!$rows) {
            return [];
        }

        $settings = $this->getSettings();
        $idProduct = (int) $product->id;
        // Sin gestión de stock, o si se admiten pedidos sin stock, todo se puede comprar
        $alwaysAvailable = !Configuration::get('PS_STOCK_MANAGEMENT')
            || Product::isAvailableWhenOutOfStock(StockAvailable::outOfStock($idProduct));
        $low = $alwaysAvailable ? 0 : (int) $settings['STRIKEOUT_LOW_STOCK'];
        $waitlist = $settings['STRIKEOUT_WAITLIST'] && Module::isEnabled('ps_waitlist');

        $groups = [];
        $combinations = [];
        foreach ($rows as $row) {
            $idGroup = (int) $row['id_attribute_group'];
            $idCombination = (int) $row['id_product_attribute'];
            if (!isset($groups[$idGroup])) {
                $groups[$idGroup] = ['id' => $idGroup, 'color' => $this->isColorGroup($row)];
            }
            if (!isset($combinations[$idCombination])) {
                $quantity = (int) $row['quantity'];
                $available = $alwaysAvailable || $quantity > 0;
                $combinations[$idCombination] = [
                    'available' => $available,
                    'low' => $available && $quantity <= $low && $low > 0,
                    'attributes' => [],
                ];
                if (!$available && $waitlist) {
                    $combinations[$idCombination]['notify'] = $this->context->link->getModuleLink('ps_waitlist', 'subscribe', [
                        'id_product' => $idProduct,
                        'id_product_attribute' => $idCombination,
                    ]);
                }
            }
            $combinations[$idCombination]['attributes'][$idGroup] = (int) $row['id_attribute'];
        }

        $images = [];
        if ($settings['STRIKEOUT_COLOR_IMAGE'] || $settings['STRIKEOUT_ZOOM']) {
            $images = $this->getColorImages([$idProduct], $this->getImageTypeName());
        }

        return [
            'id' => $idProduct,
            'groups' => array_values($groups),
            'combinations' => array_values($combinations),
            'images' => isset($images[$idProduct]) ? $images[$idProduct] : [],
        ];
    }

    /** Fotos de los colores para los listados: [id de producto => lista de fotos] */
    public function getListImages(array $idProducts)
    {
        $settings = $this->getSettings();
        if (!$settings['STRIKEOUT_LIST_IMAGE']) {
            return [];
        }

        // El doble del tamaño, para que se vea nítida en pantallas de móvil
        return $this->getColorImages($idProducts, $this->getImageTypeFor(2 * (int) $settings['STRIKEOUT_LIST_SIZE']));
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
     * Foto de cada color de uno o varios productos. Si un color tiene varias, se prefiere
     * la que comparte con menos colores (una foto general asignada a todo no los distingue).
     */
    protected function getColorImages(array $idProducts, $imageType)
    {
        $idProducts = array_filter(array_map('intval', $idProducts));
        if (!$idProducts) {
            return [];
        }
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS('SELECT DISTINCT pa.`id_product`, pac.`id_attribute`, al.`name`, ag.`is_color_group`,
                agl.`name` AS group_name, i.`id_image`, i.`position`, pl.`link_rewrite`
            FROM `' . _DB_PREFIX_ . 'product_attribute` pa
            ' . Shop::addSqlAssociation('product_attribute', 'pa') . '
            INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac ON (pac.`id_product_attribute` = pa.`id_product_attribute`)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute` a ON (a.`id_attribute` = pac.`id_attribute`)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_group` ag ON (ag.`id_attribute_group` = a.`id_attribute_group`)
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.`id_attribute` = a.`id_attribute` AND al.`id_lang` = ' . $idLang . ')
            INNER JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON (agl.`id_attribute_group` = ag.`id_attribute_group` AND agl.`id_lang` = ' . $idLang . ')
            INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_image` pai ON (pai.`id_product_attribute` = pa.`id_product_attribute`)
            INNER JOIN `' . _DB_PREFIX_ . 'image` i ON (i.`id_image` = pai.`id_image`)
            INNER JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = pa.`id_product` AND pl.`id_lang` = ' . $idLang . Shop::addSqlRestrictionOnLang('pl') . ')
            WHERE pa.`id_product` IN (' . implode(',', $idProducts) . ')
            ORDER BY i.`position` ASC');
        if (!$rows) {
            return [];
        }

        $colors = [];
        $usedBy = [];
        foreach ($rows as $row) {
            if (!$this->isColorGroup($row)) {
                continue;
            }
            $idAttribute = (int) $row['id_attribute'];
            $idImage = (int) $row['id_image'];
            $colors[(int) $row['id_product']][$idAttribute]['name'] = $row['name'];
            $colors[(int) $row['id_product']][$idAttribute]['rewrite'] = $row['link_rewrite'];
            $colors[(int) $row['id_product']][$idAttribute]['ids'][] = $idImage;
            $usedBy[$idImage][$idAttribute] = true;
        }

        $settings = $this->getSettings();
        $zoomType = $settings['STRIKEOUT_ZOOM'] ? $this->getImageTypeFor((int) $settings['STRIKEOUT_ZOOM_SIZE']) : null;
        $images = [];
        foreach ($colors as $idProduct => $attributes) {
            foreach ($attributes as $idAttribute => $color) {
                $best = $color['ids'][0];
                foreach ($color['ids'] as $idImage) {
                    if (count($usedBy[$idImage]) < count($usedBy[$best])) {
                        $best = $idImage;
                    }
                }
                $image = [
                    'id' => (int) $idAttribute,
                    'name' => $color['name'],
                    'url' => $this->context->link->getImageLink($color['rewrite'], (string) $best, $imageType),
                ];
                if ($zoomType !== null) {
                    $image['zoom'] = $this->context->link->getImageLink($color['rewrite'], (string) $best, $zoomType);
                }
                $images[$idProduct][] = $image;
            }
        }

        return $images;
    }

    public function hookDisplayFooterProduct()
    {
        // Hook alternativo por si el theme no carga bien displayHeader
        return '';
    }
}
