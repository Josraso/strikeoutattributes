/**
 * Strike Out Attributes - Frontend Logic
 *
 * Los datos (combinaciones con su disponibilidad y fotos de los colores) los
 * prepara el módulo en PHP y llegan en window.strikeoutConfig.
 */
document.addEventListener('DOMContentLoaded', function () {
    const config = window.strikeoutConfig;
    if (!config || !config.product) {
        return;
    }

    const product = config.product;
    let popup = null;
    let popupTimer = null;

    document.documentElement.style.setProperty('--strikeout-line-color', config.lineColor);
    document.documentElement.style.setProperty('--strikeout-image-size', config.imageSize + 'px');

    /** Bloques de atributos de este producto (no los de una vista rápida de otro) */
    function getRoots() {
        const forms = Array.from(document.querySelectorAll('form')).filter(function (form) {
            const id = form.querySelector('input[name="id_product"]');
            return id && Number(id.value) === product.id && form.querySelector('[name^="group["]');
        });
        return forms.length ? forms : Array.from(document.querySelectorAll('.product-variants'));
    }

    function getSelection(root) {
        const selection = {};
        product.groups.forEach(function (group) {
            const field = root.querySelector('input[name="group[' + group.id + ']"]:checked, select[name="group[' + group.id + ']"]');
            if (field && field.value) {
                selection[group.id] = Number(field.value);
            }
        });
        return selection;
    }

    /**
     * Un color está disponible si queda stock en alguna de sus combinaciones. El resto,
     * si queda con el color elegido y con lo elegido en los grupos anteriores. No se mira
     * lo elegido en los grupos posteriores: el cliente podría quedarse sin salida.
     */
    function isAvailable(group, idAttribute, selection) {
        const fixed = [];
        if (!group.color) {
            let before = true;
            product.groups.forEach(function (other) {
                if (other.id === group.id) {
                    before = false;
                } else if ((other.color || before) && selection[other.id]) {
                    fixed.push(other.id);
                }
            });
        }
        return product.combinations.some(function (combination) {
            return combination.available
                && combination.attributes[group.id] === idAttribute
                && fixed.every(function (id) {
                    return combination.attributes[id] === selection[id];
                });
        });
    }

    /** Elemento visible de un input: el que va detrás o su label */
    function getVisible(input) {
        return input.nextElementSibling
            || input.closest('label')
            || (input.id && document.querySelector('label[for="' + input.id + '"]'))
            || input;
    }

    function setStrike(element, field, strike, selected) {
        const blocked = strike && !config.allowClick;
        element.classList.toggle('strikeout-unavailable', strike);
        element.classList.toggle('strikeout-no-click', blocked);
        // El elegido nunca se deshabilita: no se enviaría en el formulario.
        // Solo se vuelve a habilitar lo que deshabilitó el propio módulo.
        if (blocked && !selected) {
            if (!field.disabled) {
                field.disabled = true;
                field.setAttribute('data-strikeout-disabled', '1');
            }
        } else if (field.hasAttribute('data-strikeout-disabled')) {
            field.disabled = false;
            field.removeAttribute('data-strikeout-disabled');
        }
    }

    function setImage(element, idAttribute) {
        const image = product.images.find(function (item) {
            return item.id === idAttribute;
        });
        if (!image) {
            return;
        }
        element.classList.add('strikeout-image');
        element.style.setProperty('background-image', 'url("' + image.url + '")', 'important');
        element.setAttribute('title', image.name);
    }

    function update() {
        hidePopup();
        getRoots().forEach(function (root) {
            const selection = getSelection(root);
            product.groups.forEach(function (group) {
                const enabled = group.color ? config.enableColor : config.enableSize;
                const name = '[name="group[' + group.id + ']"]';

                root.querySelectorAll('input' + name).forEach(function (input) {
                    const id = Number(input.value);
                    const element = getVisible(input);
                    if (group.color) {
                        setImage(element, id);
                    }
                    setStrike(element, input, enabled && !isAvailable(group, id, selection), input.checked);
                });
                root.querySelectorAll('select' + name + ' option').forEach(function (option) {
                    if (option.value) {
                        setStrike(option, option, enabled && !isAvailable(group, Number(option.value), selection), option.selected);
                    }
                });
            });
        });
    }

    function hidePopup() {
        if (popup) {
            popup.classList.remove('show');
        }
    }

    function showPopup(event) {
        // Muchos temas ponen el input transparente encima: se busca también desde su label
        const label = event.target.closest && event.target.closest('label');
        const element = event.target.closest && (event.target.closest('.strikeout-unavailable')
            || (label && label.querySelector('.strikeout-unavailable')));
        if (!element) {
            hidePopup();
            return;
        }
        popup.classList.add('show');
        const left = Math.min(event.clientX + 10, window.innerWidth - popup.offsetWidth - 10);
        popup.style.left = Math.max(10, left) + 'px';
        popup.style.top = (event.clientY + 15) + 'px';
    }

    if (config.showPopup && config.popupText) {
        popup = document.createElement('div');
        popup.className = 'strikeout-popup';
        popup.textContent = config.popupText;
        document.body.appendChild(popup);
        document.addEventListener('mousemove', showPopup);
        // En móvil no hay ratón: el aviso sale al tocar y se quita solo
        document.addEventListener('click', function (event) {
            showPopup(event);
            clearTimeout(popupTimer);
            popupTimer = setTimeout(hidePopup, 2000);
        });
    }

    document.addEventListener('change', function (event) {
        if (event.target.name && event.target.name.indexOf('group[') === 0) {
            update();
        }
    });

    // PrestaShop vuelve a pintar los atributos después de cada cambio
    if (window.prestashop && typeof window.prestashop.on === 'function') {
        window.prestashop.on('updatedProduct', function () {
            update();
            setTimeout(update, 100);
        });
    }

    update();
});
