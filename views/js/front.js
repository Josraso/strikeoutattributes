/**
 * Strike Out Attributes - Frontend Logic
 */

document.addEventListener('DOMContentLoaded', function() {
    
    // Verificar que estamos en una página de producto
    if (typeof prestashop === 'undefined' || !prestashop.page || prestashop.page.page_name !== 'product') {
        return;
    }

    const config = window.strikeoutConfig || {
        enableSize: true,
        enableColor: true,
        lineColor: '#ff0000',
        allowClick: false,
        showPopup: true,
        popupText: 'Esta opción no está disponible'
    };

    // Aplicar color de línea personalizado
    document.documentElement.style.setProperty('--strikeout-line-color', config.lineColor);

    // Crear popup tooltip si está habilitado
    let popup = null;
    if (config.showPopup) {
        popup = document.createElement('div');
        popup.className = 'strikeout-popup';
        popup.textContent = config.popupText;
        document.body.appendChild(popup);
    }

    /**
     * Función principal para actualizar el tachado
     */
    function updateStrikeOut() {
        if (!prestashop.product || !prestashop.product.attributes) {
            return;
        }

        const productForUpdate = prestashop.product;
        const groups = productForUpdate.attributes || {};
        const currentSelection = getCurrentSelection();

        // Procesar cada grupo de atributos
        Object.keys(groups).forEach(function(groupId) {
            const group = groups[groupId];
            const isColorGroup = isColorAttributeGroup(group);
            const isSizeGroup = !isColorGroup; // Asumimos que si no es color, es talla

            Object.keys(group.attributes).forEach(function(attrId) {
                const attribute = group.attributes[attrId];
                const element = findAttributeElement(groupId, attrId);
                
                if (!element) return;

                let shouldStrike = false;

                if (isColorGroup && config.enableColor) {
                    // Lógica para colores: tachar si no hay stock en ninguna talla
                    shouldStrike = !hasStockInAnySizeCombination(attrId, productForUpdate);
                } else if (isSizeGroup && config.enableSize) {
                    // Lógica para tallas: tachar si no hay stock en el color seleccionado
                    const selectedColor = currentSelection.color;
                    if (selectedColor) {
                        shouldStrike = !hasStockForColorSizeCombination(selectedColor, attrId, productForUpdate);
                    }
                }

                applyStrikeOut(element, shouldStrike);
            });
        });
    }

    /**
     * Detecta si un grupo es de color
     */
    function isColorAttributeGroup(group) {
        // Verificar por nombre del grupo (ajustar según idioma)
        const colorNames = ['color', 'colour', 'couleur', 'farbe'];
        const groupNameLower = (group.name || '').toLowerCase();
        
        if (colorNames.some(name => groupNameLower.includes(name))) {
            return true;
        }

        // Verificar si tiene atributos con el atributo de color
        const firstAttr = Object.values(group.attributes)[0];
        return firstAttr && (firstAttr.html_color_code || firstAttr.texture);
    }

    /**
     * Obtiene la selección actual del usuario
     */
    function getCurrentSelection() {
        const selection = { color: null, size: null };
        
        if (!prestashop.product || !prestashop.product.attributes) {
            return selection;
        }

        Object.keys(prestashop.product.attributes).forEach(function(groupId) {
            const group = prestashop.product.attributes[groupId];
            const isColor = isColorAttributeGroup(group);
            
            // Buscar el atributo seleccionado
            Object.keys(group.attributes).forEach(function(attrId) {
                const element = findAttributeElement(groupId, attrId);
                if (element && isElementSelected(element)) {
                    if (isColor) {
                        selection.color = attrId;
                    } else {
                        selection.size = attrId;
                    }
                }
            });
        });

        return selection;
    }

    /**
     * Verifica si un elemento está seleccionado
     */
    function isElementSelected(element) {
        if (element.tagName === 'INPUT') {
            return element.checked;
        }
        return element.classList.contains('active') || 
               element.classList.contains('selected') ||
               element.getAttribute('aria-checked') === 'true';
    }

    /**
     * Busca el elemento DOM del atributo
     */
    function findAttributeElement(groupId, attrId) {
        // Intentar varios selectores para compatibilidad con diferentes themes
        const selectors = [
            `input[name="group[${groupId}]"][value="${attrId}"]`,
            `input[data-product-attribute="${groupId}"][value="${attrId}"]`,
            `[data-product-attribute="${attrId}"]`,
            `.input-color[data-value="${attrId}"]`,
            `.product-variants-item input[value="${attrId}"]`
        ];

        for (let selector of selectors) {
            let element = document.querySelector(selector);
            if (element) {
                // Si es un input radio, buscar el span/label asociado
                if (element.tagName === 'INPUT') {
                    const label = element.nextElementSibling || 
                                  element.closest('label') ||
                                  document.querySelector(`label[for="${element.id}"]`);
                    return label || element;
                }
                return element;
            }
        }

        return null;
    }

    /**
     * Verifica si hay stock para cualquier combinación con este color
     */
    function hasStockInAnySizeCombination(colorAttrId, product) {
        const combinations = product.product_combinations || {};
        
        return Object.values(combinations).some(function(combination) {
            return combination.attributes.some(attr => attr == colorAttrId) && 
                   combination.quantity > 0 &&
                   combination.available;
        });
    }

    /**
     * Verifica si hay stock para una combinación específica de color y talla
     */
    function hasStockForColorSizeCombination(colorAttrId, sizeAttrId, product) {
        const combinations = product.product_combinations || {};
        
        return Object.values(combinations).some(function(combination) {
            const hasColor = combination.attributes.some(attr => attr == colorAttrId);
            const hasSize = combination.attributes.some(attr => attr == sizeAttrId);
            return hasColor && hasSize && combination.quantity > 0 && combination.available;
        });
    }

    /**
     * Aplica o quita el estilo de tachado
     */
    function applyStrikeOut(element, shouldStrike) {
        if (shouldStrike) {
            element.classList.add('strikeout-unavailable');
            
            if (!config.allowClick) {
                element.classList.add('strikeout-no-click');
                
                // Deshabilitar el input si existe
                if (element.tagName === 'INPUT') {
                    element.disabled = true;
                }
                const input = element.querySelector('input') || 
                             element.previousElementSibling;
                if (input && input.tagName === 'INPUT') {
                    input.disabled = true;
                }
            }

            // Agregar eventos para el popup
            if (config.showPopup && popup) {
                element.addEventListener('mouseenter', showPopup);
                element.addEventListener('mousemove', movePopup);
                element.addEventListener('mouseleave', hidePopup);
            }
        } else {
            element.classList.remove('strikeout-unavailable', 'strikeout-no-click');
            
            // Rehabilitar el input
            if (element.tagName === 'INPUT') {
                element.disabled = false;
            }
            const input = element.querySelector('input') || 
                         element.previousElementSibling;
            if (input && input.tagName === 'INPUT') {
                input.disabled = false;
            }

            // Quitar eventos del popup
            if (popup) {
                element.removeEventListener('mouseenter', showPopup);
                element.removeEventListener('mousemove', movePopup);
                element.removeEventListener('mouseleave', hidePopup);
            }
        }
    }

    /**
     * Funciones para el popup
     */
    function showPopup(e) {
        if (!popup) return;
        popup.classList.add('show');
        movePopup(e);
    }

    function movePopup(e) {
        if (!popup) return;
        popup.style.left = (e.clientX + 10) + 'px';
        popup.style.top = (e.clientY + 10) + 'px';
    }

    function hidePopup() {
        if (!popup) return;
        popup.classList.remove('show');
    }

    /**
     * Inicializar y escuchar eventos
     */
    function init() {
        // Actualizar al cargar
        updateStrikeOut();

        // Escuchar cambios en el producto (prestashop events)
        prestashop.on('updatedProduct', function(event) {
            setTimeout(updateStrikeOut, 100);
        });

        // Escuchar clicks en atributos para actualizar dinámicamente
        document.addEventListener('click', function(e) {
            const target = e.target.closest('.product-variants-item input, .input-color, [data-product-attribute]');
            if (target) {
                setTimeout(updateStrikeOut, 50);
            }
        });

        // Observer para detectar cambios en el DOM (para themes dinámicos)
        const observer = new MutationObserver(function(mutations) {
            let shouldUpdate = false;
            mutations.forEach(function(mutation) {
                if (mutation.addedNodes.length || mutation.attributeName === 'class') {
                    shouldUpdate = true;
                }
            });
            if (shouldUpdate) {
                updateStrikeOut();
            }
        });

        const productContainer = document.querySelector('.product-variants, #product-variants');
        if (productContainer) {
            observer.observe(productContainer, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['class']
            });
        }
    }

    // Iniciar el módulo
    init();
});