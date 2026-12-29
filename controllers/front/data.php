<?php
/**
 * Datos para el JavaScript del módulo (solo lectura):
 * - product=ID: combinaciones y fotos de un producto, para la vista rápida.
 * - ids=1,2,3: fotos de los colores de los productos de un listado.
 *
 * @author josra
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class StrikeoutattributesDataModuleFrontController extends ModuleFrontController
{
    public function initContent()
    {
        $data = [];
        $idProduct = (int) Tools::getValue('product');
        if ($idProduct) {
            $product = new Product($idProduct, false, (int) $this->context->language->id);
            if (Validate::isLoadedObject($product) && $product->active && $product->isAssociatedToShop()) {
                $data = $this->module->getProductData($product);
            }
        } else {
            $ids = array_slice(explode(',', (string) Tools::getValue('ids')), 0, 200);
            $data = $this->module->getListImages($ids);
        }

        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        // Como objeto aunque esté vacío o los id sean correlativos
        echo json_encode((object) $data);
        exit;
    }
}
