/**
 * Strike Out Attributes - Frontend Logic
 *
 * Los datos (combinaciones con su disponibilidad y fotos de los colores) los
 * prepara el módulo en PHP: los de la ficha llegan en window.strikeoutConfig y
 * los de la vista rápida y los listados se piden a config.dataUrl.
 */
document.addEventListener('DOMContentLoaded', function () {
    const config = window.strikeoutConfig;
    if (!config || !config.products) {
        return;
    }

    const products = new Map(); // id => datos, o null mientras se piden
    const listImages = new Map(); // id => fotos, o null mientras se piden
    const tapped = new WeakMap(); // formulario => atributo agotado que se ha tocado
    const canHover = !window.matchMedia || window.matchMedia('(hover: hover)').matches;
    const html = document.documentElement;
    let popup = null;
    let popupImage = null;
    let popupText = null;
    let popupTimer = null;
    let scanTimer = null;

    config.products.forEach(function (product) {
        products.set(product.id, product);
    });
    html.classList.add('strikeout-mode-' + config.mode);
    html.style.setProperty('--strikeout-line-color', config.lineColor);
    html.style.setProperty('--strikeout-image-size', config.imageSize + 'px');
    html.style.setProperty('--strikeout-list-size', config.listSize + 'px');
    html.style.setProperty('--strikeout-zoom-size', config.zoomSize + 'px');

    /* ---------------------------------------------------------------- */
    /* Disponibilidad                                                    */
    /* ---------------------------------------------------------------- */

    function getSelection(root, product) {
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
    function getState(product, group, idAttribute, selection) {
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
        const available = product.combinations.filter(function (combination) {
            return combination.available
                && combination.attributes[group.id] === idAttribute
                && fixed.every(function (id) {
                    return combination.attributes[id] === selection[id];
                });
        });
        const onlyColors = product.groups.every(function (other) {
            return other.color;
        });
        return {
            available: available.length > 0,
            low: (!group.color || onlyColors) && available.length > 0 && available.every(function (combination) {
                return combination.low;
            })
        };
    }

    /** Combinación exacta de lo elegido, cambiando si acaso un atributo */
    function findCombination(product, selection, change) {
        return product.combinations.find(function (combination) {
            return product.groups.every(function (group) {
                const wanted = change && change.group === group.id ? change.id : selection[group.id];
                return combination.attributes[group.id] === wanted;
            });
        });
    }

    /* ---------------------------------------------------------------- */
    /* Ficha y vista rápida                                              */
    /* ---------------------------------------------------------------- */

    /** Elemento visible de un input: el que va detrás o su label */
    function getVisible(input) {
        return input.nextElementSibling
            || input.closest('label')
            || (input.id && document.querySelector('label[for="' + input.id + '"]'))
            || input;
    }

    /** Caja entera de una opción, para poder ocultarla */
    function getBox(input, visible) {
        return input.parentElement.closest('li, .input-container, .product-variant__radio, .product-variant__color')
            || input.closest('label')
            || visible;
    }

    function setState(element, field, box, state, strike, selected) {
        const hide = strike && config.mode === 'hide' && !selected;
        const blocked = strike && (!config.allowClick || hide);
        element.classList.toggle('strikeout-unavailable', strike);
        element.classList.toggle('strikeout-no-click', blocked);
        element.classList.toggle('strikeout-low', !strike && state.low);
        box.classList.toggle('strikeout-hidden', hide);
        if (field.tagName === 'OPTION') {
            field.hidden = hide;
        }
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

    /** Pone la foto en el cuadrado de color y/o la deja preparada para ampliarla */
    function setImage(element, image, replace, className) {
        if (image.zoom && element.getAttribute('data-strikeout-zoom') !== image.zoom) {
            element.setAttribute('data-strikeout-zoom', image.zoom);
        }
        const background = 'url("' + image.url + '")';
        if (!replace || (element.classList.contains('strikeout-image') && element.style.backgroundImage === background)) {
            return;
        }
        element.classList.add('strikeout-image');
        if (className) {
            element.classList.add(className);
        }
        element.style.setProperty('background-image', background, 'important');
        if (!element.title) {
            element.title = image.name;
        }
    }

    function updateForm(root, product) {
        const selection = getSelection(root, product);

        product.groups.forEach(function (group) {
            const enabled = group.color ? config.enableColor : config.enableSize;
            const name = '[name="group[' + group.id + ']"]';

            root.querySelectorAll('input' + name).forEach(function (input) {
                const id = Number(input.value);
                const element = getVisible(input);
                const state = getState(product, group, id, selection);
                const image = group.color && product.images.find(function (item) {
                    return item.id === id;
                });
                if (image) {
                    // En Hummingbird el cuadrado de color está dentro del label
                    const inner = element.tagName === 'LABEL' && element.querySelector('.color');
                    setImage(inner || element, image, config.colorImage);
                }
                element.strikeout = { root: root, group: group.id, id: id };
                setState(element, input, getBox(input, element), state, enabled && !state.available, input.checked);
            });
            root.querySelectorAll('select' + name + ' option').forEach(function (option) {
                if (option.value) {
                    const state = getState(product, group, Number(option.value), selection);
                    setState(option, option, option, state, enabled && !state.available, option.selected);
                }
            });
        });

        updateInfo(root, product, selection);
    }

    /** Línea bajo los atributos: últimas unidades, o el enlace para apuntarse al aviso */
    function updateInfo(root, product, selection) {
        const change = tapped.get(root);
        const combination = findCombination(product, selection, change);
        let text = '';
        let url = '';

        if (combination && combination.low) {
            text = config.texts.low;
        } else if (combination && !combination.available && combination.notify
            // Si ps_waitlist ya enseña su botón para la combinación elegida, no se repite
            && (change || !root.ownerDocument.querySelector('.waitlist-btn'))) {
            text = (change && change.name ? change.name + ': ' : '') + config.texts.out;
            url = combination.notify;
        }

        let info = root.querySelector('.strikeout-info');
        const key = text + '|' + url;
        if (info && info.getAttribute('data-key') === key) {
            return;
        }
        if (info) {
            info.remove();
        }
        if (!text) {
            return;
        }
        info = document.createElement('div');
        info.className = 'strikeout-info' + (url ? '' : ' strikeout-info-low');
        info.setAttribute('data-key', key);
        info.setAttribute('role', 'status');
        info.textContent = text;
        if (url) {
            const link = document.createElement('a');
            link.href = url;
            link.rel = 'nofollow';
            link.textContent = config.texts.notify;
            info.append('. ', link);
        }
        const fields = root.querySelectorAll('[name^="group["]');
        const last = fields[fields.length - 1];
        const block = last.closest('.product-variants, .js-product-variants');
        if (block) {
            block.appendChild(info);
        } else {
            (last.closest('ul, select, fieldset') || last.parentElement).insertAdjacentElement('afterend', info);
        }
    }

    /* ---------------------------------------------------------------- */
    /* Búsqueda de fichas, vistas rápidas y listados en la página         */
    /* ---------------------------------------------------------------- */

    function request(params, done) {
        const url = config.dataUrl + (config.dataUrl.indexOf('?') === -1 ? '?' : '&') + params;
        fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(done)
            .catch(function (error) {
                console.warn('strikeoutattributes: no se pudieron cargar los datos (' + error.message + ')');
            });
    }

    function scanForms() {
        let found = false;
        document.querySelectorAll('form').forEach(function (form) {
            const input = form.querySelector('input[name="id_product"]');
            if (!input || !form.querySelector('[name^="group["]')) {
                return;
            }
            const id = Number(input.value);
            found = found || (config.products.length > 0 && config.products[0].id === id);
            const product = products.get(id);
            if (product && product.groups) {
                updateForm(form, product);
            } else if (!products.has(id) && config.quickview) {
                products.set(id, null);
                request('product=' + id, function (data) {
                    products.set(id, data);
                    scan();
                });
            }
        });
        // Temas que sacan los atributos fuera del formulario
        if (!found && config.products.length) {
            document.querySelectorAll('.product-variants, .js-product-variants').forEach(function (root) {
                if (root.querySelector('[name^="group["]')) {
                    updateForm(root, config.products[0]);
                }
            });
        }
    }

    function scanLists() {
        const missing = [];
        document.querySelectorAll('.variant-links a, [data-id-product] a.color, [data-id-product] a.texture').forEach(function (link) {
            const item = link.closest('[data-id-product]');
            const id = item ? Number(item.getAttribute('data-id-product')) : 0;
            if (!id) {
                return;
            }
            if (!listImages.has(id)) {
                listImages.set(id, null);
                missing.push(id);
                return;
            }
            const name = (link.title || link.textContent).trim();
            const image = (listImages.get(id) || []).find(function (candidate) {
                return candidate.name.trim() === name;
            });
            if (image) {
                setImage(link, image, true, 'strikeout-image-list');
            }
        });
        for (let i = 0; i < missing.length; i += 100) {
            const ids = missing.slice(i, i + 100);
            request('ids=' + ids.join(','), function (data) {
                ids.forEach(function (id) {
                    listImages.set(id, data[id] || []);
                });
                scan();
            });
        }
    }

    function scan() {
        scanForms();
        if (config.listImage) {
            scanLists();
        }
    }

    function scanSoon() {
        clearTimeout(scanTimer);
        scanTimer = setTimeout(scan, 50);
    }

    /* ---------------------------------------------------------------- */
    /* Aviso y foto ampliada                                             */
    /* ---------------------------------------------------------------- */

    /** Muchos temas ponen el input transparente encima: se busca también desde su label */
    function findFrom(target, selector) {
        if (!target.closest) {
            return null;
        }
        const label = target.closest('label');
        return target.closest(selector) || (label && label.querySelector(selector));
    }

    function hidePopup() {
        popup.classList.remove('show');
    }

    function showPopup(event) {
        const out = findFrom(event.target, '.strikeout-unavailable');
        const low = !out && findFrom(event.target, '.strikeout-low');
        const zoom = canHover && findFrom(event.target, '[data-strikeout-zoom]');
        const text = out && config.showPopup ? config.texts.out : (low ? config.texts.low : '');
        if (!text && !zoom) {
            hidePopup();
            return;
        }
        popupText.textContent = text;
        popupText.hidden = !text;
        popupImage.hidden = !zoom;
        if (zoom && popupImage.getAttribute('src') !== zoom.getAttribute('data-strikeout-zoom')) {
            popupImage.src = zoom.getAttribute('data-strikeout-zoom');
        }
        popup.classList.toggle('strikeout-popup-zoom', !!zoom);
        popup.classList.add('show');

        // Siempre dentro de la ventana: si no cabe debajo del ratón, va encima
        const left = Math.min(event.clientX + 10, window.innerWidth - popup.offsetWidth - 10);
        let top = event.clientY + 15;
        if (top + popup.offsetHeight > window.innerHeight - 10) {
            top = event.clientY - popup.offsetHeight - 15;
        }
        popup.style.left = Math.max(10, left) + 'px';
        popup.style.top = Math.max(10, top) + 'px';
    }

    popup = document.createElement('div');
    popup.className = 'strikeout-popup';
    popupImage = document.createElement('img');
    popupImage.alt = '';
    popupText = document.createElement('span');
    popup.append(popupImage, popupText);
    document.body.appendChild(popup);
    document.addEventListener('mousemove', showPopup);

    document.addEventListener('click', function (event) {
        // En móvil no hay ratón: el aviso sale al tocar y se quita solo
        showPopup(event);
        clearTimeout(popupTimer);
        popupTimer = setTimeout(hidePopup, 2000);

        const element = findFrom(event.target, '.strikeout-no-click');
        if (element && element.strikeout) {
            tapped.set(element.strikeout.root, { group: element.strikeout.group, id: element.strikeout.id, name: (element.title || element.textContent).trim().replace(/\s+/g, ' ') });
            scan();
        }
    });

    document.addEventListener('change', function (event) {
        if (event.target.name && event.target.name.indexOf('group[') === 0) {
            const root = event.target.closest('form') || event.target.closest('.product-variants, .js-product-variants');
            if (root) {
                tapped.delete(root);
            }
            scan();
        }
    });

    // Vista rápida, filtros, paginación y cada vez que PrestaShop repinta los atributos
    new MutationObserver(function (mutations) {
        const added = mutations.some(function (mutation) {
            return Array.from(mutation.addedNodes).some(function (node) {
                return node.nodeType === 1 && !node.classList.contains('strikeout-info');
            });
        });
        if (added) {
            scanSoon();
        }
    }).observe(document.body, { childList: true, subtree: true });

    scan();
});
