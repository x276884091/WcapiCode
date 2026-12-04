/* CMS 原生字段组件，不依赖 layui。 */
(function (window, document) {
    'use strict';

    var Theme = window.Theme = window.Theme || {};
    var $ = Theme.$;

    function list(value) {
        if (value == null || value === '') return [];
        return String(value).split(',').map(function (item) { return item.trim(); }).filter(Boolean);
    }

    var CmsFields = {
        fieldlist: {
            parse: function (value, custom) {
                var data;
                try { data = JSON.parse(value || ''); } catch (error) { return []; }
                if (Array.isArray(data)) return data;
                if (!data || typeof data !== 'object') return [];
                if (custom) return Object.keys(data).map(function (key) { return data[key]; });
                return Object.keys(data).map(function (key) {
                    return {key: key, value: data[key]};
                });
            },
            serialize: function (rows, custom) {
                var result = custom ? [] : {};
                (rows || []).forEach(function (row) {
                    if (custom) result.push(row);
                    else if (row && String(row.key || '').trim() !== '') result[row.key] = row.value == null ? '' : row.value;
                });
                return JSON.stringify(result);
            }
        },
        selects: {
            values: list
        },
        selectpage: {
            params: function (options) {
                options = options || {};
                var words = [];
                (options.words || []).forEach(function (word) {
                    words = words.concat(String(word).split(/[\s　]+/).filter(Boolean));
                });
                var orderBy = Array.isArray(options.orderBy) ? options.orderBy.slice() : String(options.orderBy || 'id').split(/\s+/).filter(Boolean);
                if (!orderBy.length) orderBy = ['id'];
                if (orderBy.length < 2 || !/^(asc|desc)$/i.test(String(orderBy[1]))) orderBy[1] = 'asc';
                var showField = String(options.showField || 'name').split(',')[0].trim() || 'name';
                var params = {
                    pageNumber: Number(options.page) || 1,
                    pageSize: Number(options.pageSize) || 10,
                    andOr: String(options.andOr || 'and').toUpperCase() === 'OR' ? 'OR' : 'AND',
                    'orderBy[]': orderBy,
                    showField: showField,
                    keyField: options.keyField || 'id',
                    'searchField[]': options.searchField || [showField],
                    isTree: options.isTree ? 1 : 0,
                    isHtml: options.isHtml ? 1 : 0
                };
                if (options.keyValue != null && options.keyValue !== '') params.keyValue = String(options.keyValue);
                else params['q_word[]'] = words;
                Object.keys(options.custom || {}).forEach(function (key) {
                    params['custom[' + key + ']'] = options.custom[key];
                });
                return params;
            },
            rows: function (response) {
                response = response || {};
                return {rows: Array.isArray(response.data) ? response.data : [], count: Number(response.count) || 0};
            },
            hasMore: function (page, pageSize, count) {
                return Number(count) > 0 && Number(page) * Number(pageSize) < Number(count);
            }
        },
        urls: {
            list: function (value) {
                return list(value).filter(function (item, index, items) { return items.indexOf(item) === index; });
            },
            join: function (value) {
                return this.list(value).join(',');
            },
            append: function (current, value, multiple) {
                value = String(value || '').trim();
                if (!multiple) return value;
                return this.join(String(current || '') + ',' + value);
            }
        }
    };

    function attr(element, name, fallback) {
        var value = element.getAttribute(name);
        return value == null || value === '' ? fallback : value;
    }

    function flag(value) {
        return value === true || value === 'true' || value === '1';
    }

    function escape(value) {
        return $('<div/>').text(value == null ? '' : value).html();
    }

    function escapeAttr(value) {
        return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#39;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function renderFieldlist(container) {
        var custom = flag(container.getAttribute('data-custom'));
        var textarea = container.querySelector('textarea');
        var body = container.querySelector('.fieldlist-items');
        if (!textarea || !body) return;
        body.innerHTML = '';
        CmsFields.fieldlist.parse(textarea.value, custom).forEach(function (row) {
            var item = document.createElement('div');
            item.className = 'fieldlist-item';
            item.innerHTML = '<input type="text" class="form-control fieldlist-key" placeholder="键" value="' + escapeAttr(row.key) + '">' +
                '<input type="text" class="form-control fieldlist-value" placeholder="值" value="' + escapeAttr(row.value) + '">' +
                '<button type="button" class="btn btn-sm btn-outline-danger fieldlist-remove" aria-label="删除"><i class="ti ti-x"></i></button>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary fieldlist-up" aria-label="上移"><i class="ti ti-arrow-up"></i></button>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary fieldlist-down" aria-label="下移"><i class="ti ti-arrow-down"></i></button>';
            Object.keys(row).forEach(function (key) {
                if (key === 'key' || key === 'value') return;
                var input = document.createElement('input');
                input.type = 'hidden';
                input.className = 'fieldlist-extra';
                input.setAttribute('data-field', key);
                input.value = row[key] == null ? '' : row[key];
                item.appendChild(input);
            });
            body.appendChild(item);
        });
    }

    function refreshFieldlist(container) {
        var textarea = container.querySelector('textarea');
        var rows = Array.prototype.map.call(container.querySelectorAll('.fieldlist-item'), function (item) {
            var row = {key: item.querySelector('.fieldlist-key').value, value: item.querySelector('.fieldlist-value').value};
            Array.prototype.forEach.call(item.querySelectorAll('.fieldlist-extra'), function (input) { row[input.getAttribute('data-field')] = input.value; });
            return row;
        });
        textarea.value = CmsFields.fieldlist.serialize(rows, flag(container.getAttribute('data-custom')));
    }

    function initFieldlist(container) {
        if (container.getAttribute('data-fieldlist-ready')) return;
        container.setAttribute('data-fieldlist-ready', '1');
        renderFieldlist(container);
        $(container).on('input change', '.fieldlist-key,.fieldlist-value,.fieldlist-extra', function () { refreshFieldlist(container); });
        $(container).on('click', '.fieldlist-append', function () {
            var item = document.createElement('div');
            item.className = 'fieldlist-item';
            item.innerHTML = '<input type="text" class="form-control fieldlist-key" placeholder="键"><input type="text" class="form-control fieldlist-value" placeholder="值"><button type="button" class="btn btn-sm btn-outline-danger fieldlist-remove" aria-label="删除"><i class="ti ti-x"></i></button><button type="button" class="btn btn-sm btn-outline-secondary fieldlist-up" aria-label="上移"><i class="ti ti-arrow-up"></i></button><button type="button" class="btn btn-sm btn-outline-secondary fieldlist-down" aria-label="下移"><i class="ti ti-arrow-down"></i></button>';
            container.querySelector('.fieldlist-items').appendChild(item);
            refreshFieldlist(container);
        });
        $(container).on('click', '.fieldlist-remove', function () {
            this.closest('.fieldlist-item').remove();
            refreshFieldlist(container);
        });
        $(container).on('click', '.fieldlist-up,.fieldlist-down', function () {
            var item = this.closest('.fieldlist-item');
            var body = item.parentNode;
            var target = this.classList.contains('fieldlist-up') ? item.previousElementSibling : item.nextElementSibling;
            if (!target) return;
            body.insertBefore(item, this.classList.contains('fieldlist-up') ? target : target.nextSibling);
            refreshFieldlist(container);
        });
    }

    function initSelects(container) {
        if (container.getAttribute('data-selects-ready')) return;
        container.setAttribute('data-selects-ready', '1');
        var select = document.createElement('select');
        select.className = 'form-select';
        select.name = container.getAttribute('data-name') + '[]';
        select.multiple = true;
        var options;
        try { options = JSON.parse(container.getAttribute('data-list') || '{}'); } catch (error) { options = {}; }
        Object.keys(options).forEach(function (key) {
            var option = document.createElement('option');
            option.value = key;
            option.textContent = options[key];
            option.selected = CmsFields.selects.values(container.getAttribute('data-value')).indexOf(key) >= 0;
            select.appendChild(option);
        });
        container.appendChild(select);
    }

    function selectedLabel(row, key, field) {
        return row[key] + (row[field] && String(row[key]) !== String(row[field]) ? ' · ' + row[field] : '');
    }

    function initSelectpage(input) {
        if (input.getAttribute('data-selectpage-ready')) return;
        var source = input.getAttribute('data-source');
        if (!source) return;
        var multiple = flag(input.getAttribute('data-multiple'));
        var key = input.getAttribute('data-primary-key') || 'id';
        var field = input.getAttribute('data-field') || 'name';
        var max = Number(input.getAttribute('data-max-select-limit')) || 20;
        var selected = CmsFields.selects.values(input.value);
        var shell = document.createElement('div');
        shell.className = 'selectpage-shell';
        input.parentNode.insertBefore(shell, input);
        shell.appendChild(input);
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('data-selectpage-ready', '1');
        var results = document.createElement('div');
        results.className = 'selectpage-results d-none';
        shell.appendChild(results);
        var page = 1;
        var timer;
        var loading = false;
        var pageSize = Number(input.getAttribute('data-page-size')) || 10;
        var pagination = flag(attr(input, 'data-pagination', 'true'));
        var moreButton;

        function sync() {
            input.value = selected.join(',');
        }
        function render(rows, append, count) {
            if (!append) {
                results.innerHTML = '';
                moreButton = null;
            }
            rows.forEach(function (row) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'selectpage-option';
                button.innerHTML = '<span>' + escape(selectedLabel(row, key, field)) + '</span>' + (multiple ? '<i class="ti ti-check"></i>' : '');
                button.addEventListener('click', function () {
                    if (!multiple) selected = [String(row[key])];
                    else if (selected.indexOf(String(row[key])) >= 0) selected = selected.filter(function (value) { return value !== String(row[key]); });
                    else if (selected.length < max) selected.push(String(row[key]));
                    else Theme.dialog.msg('最多选择 ' + max + ' 项', 'error');
                    sync();
                    results.classList.add('d-none');
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                });
                if (moreButton) results.insertBefore(button, moreButton);
                else results.appendChild(button);
            });
            if (pagination && CmsFields.selectpage.hasMore(page, pageSize, count)) {
                if (!moreButton) {
                    moreButton = document.createElement('button');
                    moreButton.type = 'button';
                    moreButton.className = 'selectpage-more';
                    moreButton.textContent = '加载更多';
                    moreButton.addEventListener('click', function () {
                        if (loading) return;
                        page++;
                        load([input.value], true);
                    });
                    results.appendChild(moreButton);
                }
                moreButton.hidden = false;
            } else if (moreButton) moreButton.hidden = true;
        }
        function load(words, append) {
            if (loading) return;
            loading = true;
            if (moreButton) moreButton.disabled = true;
            var params = CmsFields.selectpage.params({
                words: words, page: page, pageSize: pageSize,
                andOr: 'and', orderBy: String(input.getAttribute('data-order-by') || 'id').split(' '),
                showField: field, keyField: key, searchField: [field]
            });
            $.getJSON(source, params).done(function (response) {
                var data = CmsFields.selectpage.rows(response);
                render(data.rows, append, data.count);
                results.classList.remove('d-none');
            }).fail(function () { Theme.dialog.msg('选项加载失败，请重试', 'error'); }).always(function () {
                loading = false;
                if (moreButton) moreButton.disabled = false;
            });
        }
        input.addEventListener('focus', function () {
            if (!selected.length) load([]);
            else {
                var params = CmsFields.selectpage.params({page: 1, pageSize: 10, orderBy: ['id', 'asc'], showField: field, keyField: key, keyValue: selected.join(',')});
                $.getJSON(source, params).done(function (response) {
                    var data = CmsFields.selectpage.rows(response);
                    render(data.rows, false, data.count);
                    results.classList.remove('d-none');
                });
            }
        });
        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(function () { page = 1; load([input.value]); }, 250);
        });
        document.addEventListener('click', function (event) { if (!shell.contains(event.target)) results.classList.add('d-none'); });
    }

    function initTags(input) {
        if (input.getAttribute('data-tags-ready')) return;
        input.setAttribute('data-tags-ready', '1');
        var values = CmsFields.selects.values(input.value);
        var shell = document.createElement('div');
        shell.className = 'cms-tags';
        input.parentNode.insertBefore(shell, input);
        shell.appendChild(input);
        var tags = document.createElement('div');
        tags.className = 'cms-tag-list';
        shell.appendChild(tags);
        function render() {
            tags.innerHTML = '';
            values.forEach(function (value) {
                var tag = document.createElement('span');
                tag.className = 'cms-tag';
                tag.textContent = value;
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'cms-tag-remove';
                remove.setAttribute('aria-label', '删除 ' + value);
                remove.textContent = '×';
                remove.addEventListener('click', function () { values = values.filter(function (item) { return item !== value; }); render(); });
                tag.appendChild(remove);
                tags.appendChild(tag);
            });
            input.value = values.join(',');
        }
        input.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' && event.key !== ',') return;
            event.preventDefault();
            var value = input.value.trim();
            if (value && values.indexOf(value) < 0) values.push(value);
            input.value = '';
            render();
        });
        input.addEventListener('blur', function () {
            var value = input.value.trim();
            if (value && values.indexOf(value) < 0) values.push(value);
            input.value = '';
            render();
        });
        input.addEventListener('cms:add-tags', function (event) {
            CmsFields.selects.values(event.values).forEach(function (value) {
                if (values.indexOf(value) < 0) values.push(value);
            });
            render();
        });
        render();
    }

    function renderUpload(picker) {
        if (picker.getAttribute('data-upload-ready')) return;
        picker.setAttribute('data-upload-ready', '1');
        var input = document.getElementById(picker.getAttribute('data-input-id'));
        var preview = document.getElementById(picker.getAttribute('data-preview-id'));
        var type = picker.getAttribute('data-type') || 'image';
        var multiple = flag(picker.getAttribute('data-multiple'));
        var fileInput = document.createElement('input');
        fileInput.type = 'file';
        fileInput.accept = type === 'image' ? 'image/*' : '';
        if (multiple) fileInput.multiple = true;
        fileInput.className = 'theme-upload-input';
        picker.appendChild(fileInput);
        function renderPreview() {
            if (!preview) return;
            preview.innerHTML = '';
            CmsFields.urls.list(input.value).forEach(function (url) {
                var item = document.createElement('li');
                item.className = 'upload-preview-item';
                if (type === 'image') item.innerHTML = '<img src="' + escapeAttr(url) + '" alt="已上传图片">';
                else item.innerHTML = '<a href="' + escapeAttr(url) + '" target="_blank" rel="noopener">' + escape(url.split('/').pop()) + '</a>';
                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'upload-preview-remove';
                remove.setAttribute('aria-label', '移除附件');
                remove.innerHTML = '<i class="ti ti-x"></i>';
                remove.addEventListener('click', function () {
                    item.remove();
                    input.value = CmsFields.urls.join(Array.prototype.map.call(preview.querySelectorAll('[data-url]'), function (node) { return node.getAttribute('data-url'); }).join(','));
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                });
                if (type === 'image') item.querySelector('img').setAttribute('data-url', url);
                else item.querySelector('a').setAttribute('data-url', url);
                item.appendChild(remove);
                preview.appendChild(item);
            });
        }
        renderPreview();
        fileInput.addEventListener('change', function () {
            if (!this.files || !this.files.length) return;
            var files = Array.prototype.slice.call(this.files);
            var formData = new FormData();
            formData.append('thumb', window.GV && GV.site ? GV.site.upload_thumb_water || '' : '');
            formData.append('watermark', window.GV && GV.site ? GV.site.upload_thumb_water_pic || '' : '');
            Theme.upload.sequence(files, function (file) {
                var data = new FormData();
                data.append('file', file);
                data.append('thumb', formData.get('thumb'));
                data.append('watermark', formData.get('watermark'));
                return $.ajax({url: type === 'image' ? GV.image_upload_url : GV.file_upload_url, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json'});
            }).then(function (results) {
                var successes = 0;
                var failures = 0;
                results.forEach(function (result) {
                    if (result.error || !result.response || !(result.response.url || result.response.path)) { failures++; return; }
                    successes++;
                    input.value = CmsFields.urls.append(input.value, result.response.url || result.response.path, multiple);
                });
                if (successes) {
                    renderPreview();
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                    Theme.dialog.msg('成功上传 ' + successes + ' 个文件', 'success');
                }
                if (failures) Theme.dialog.msg(failures + ' 个文件上传失败', 'error');
            });
            this.value = '';
        });
    }

    function initColor(input) {
        if (input.getAttribute('data-color-ready')) return;
        var picker = input.parentNode.querySelector('.cms-color-picker');
        if (!picker) return;
        input.setAttribute('data-color-ready', '1');
        picker.value = /^#[0-9a-f]{6}$/i.test(input.value) ? input.value : '#066fd1';
        picker.addEventListener('input', function () { input.value = this.value; });
        input.addEventListener('change', function () { if (/^#[0-9a-f]{6}$/i.test(this.value)) picker.value = this.value; });
    }

    function initRichText(textarea) {
        if (textarea.getAttribute('data-rich-text-ready')) return;
        textarea.setAttribute('data-rich-text-ready', '1');
        var shell = document.createElement('div');
        shell.className = 'cms-rich-text';
        textarea.parentNode.insertBefore(shell, textarea);
        shell.appendChild(textarea);
        textarea.classList.add('d-none');
        var toolbar = document.createElement('div');
        toolbar.className = 'cms-rich-toolbar';
        toolbar.setAttribute('role', 'toolbar');
        toolbar.setAttribute('aria-label', '富文本格式');
        shell.appendChild(toolbar);
        var editor = document.createElement('div');
        editor.className = 'cms-rich-editor form-control';
        editor.contentEditable = 'true';
        editor.setAttribute('role', 'textbox');
        editor.setAttribute('aria-multiline', 'true');
        editor.setAttribute('aria-label', attr(textarea, 'data-label', textarea.id || '正文'));
        editor.innerHTML = textarea.value;
        shell.appendChild(editor);

        function sync() {
            textarea.value = editor.innerHTML;
            textarea.dispatchEvent(new Event('change', {bubbles: true}));
        }
        function button(icon, label, attribute, value, callback) {
            var node = document.createElement('button');
            node.type = 'button';
            node.className = 'btn btn-sm btn-outline-secondary';
            node.title = label;
            node.setAttribute('aria-label', label);
            node.setAttribute(attribute, value);
            node.innerHTML = '<i class="ti ti-' + icon + '"></i>';
            node.addEventListener('mousedown', function (event) { event.preventDefault(); });
            node.addEventListener('click', callback);
            toolbar.appendChild(node);
            return node;
        }
        editor.addEventListener('input', sync);
        [
            ['bold', '加粗', 'ti-bold'], ['italic', '斜体', 'ti-italic'],
            ['underline', '下划线', 'ti-underline'], ['strikeThrough', '删除线', 'ti-strikethrough'],
            ['formatBlock', '正文', 'ti-text-size', 'p'], ['formatBlock', '二级标题', 'ti-h-2', 'h2'],
            ['formatBlock', '三级标题', 'ti-h-3', 'h3'], ['insertUnorderedList', '无序列表', 'ti-list'],
            ['insertOrderedList', '有序列表', 'ti-list-numbers'], ['removeFormat', '清除格式', 'ti-format-clear'],
            ['undo', '撤销', 'ti-arrow-back-up'], ['redo', '重做', 'ti-arrow-forward-up']
        ].forEach(function (item) {
            button(item[2], item[1], 'data-command', item[0], function () {
                editor.focus();
                document.execCommand(item[0], false, item[3] == null ? null : item[3]);
                sync();
            });
        });
        button('ti-photo', '上传图片', 'data-action', 'upload-image', function () {
            if (imageInput) imageInput.click();
        });
        var imageInput = document.createElement('input');
        imageInput.type = 'file';
        imageInput.accept = 'image/*';
        imageInput.className = 'd-none';
        imageInput.setAttribute('aria-label', '选择富文本图片');
        toolbar.appendChild(imageInput);
        imageInput.addEventListener('change', function () {
            var file = this.files && this.files[0];
            imageInput.value = '';
            if (!file) return;
            var data = new FormData();
            data.append('file', file);
            if (window.GV && window.GV.site) {
                data.append('thumb', window.GV.site.upload_thumb_water || '');
                data.append('watermark', window.GV.site.upload_thumb_water_pic || '');
            }
            $.ajax({url: window.GV.image_upload_url, type: 'POST', data: data, processData: false, contentType: false, dataType: 'json'}).then(function (response) {
                var url = response && (response.url || response.path);
                if (!url) {
                    Theme.dialog.msg('图片上传失败', 'error');
                    return;
                }
                editor.focus();
                document.execCommand('insertImage', false, url);
                sync();
            }, function () { Theme.dialog.msg('图片上传失败', 'error'); });
        });
        button('ti-file-download', '图片本地化', 'data-action', 'localize-images', function () {
            $.post('/attachment/Attachments/geturlfile', {content: editor.innerHTML, type: 'images'}, function (html) {
                editor.innerHTML = html;
                sync();
                Theme.dialog.msg('图片本地化完成', 'success');
            }, 'html');
        });
        button('ti-alert-circle', '检测违禁词', 'data-action', 'filter-words', function () {
            Theme.request.post({url: 'admin/ajax/filterWord', data: {content: editor.innerHTML}}, function (response) {
                if (Number(response.code) === 0 && Array.isArray(response.data)) Theme.dialog.msg('违禁词：' + response.data.join(','), 'error');
                else Theme.dialog.msg('内容没有违禁词', 'success');
            });
        });
        if (window.GV && window.GV.ueditor_getwords_url) {
            button('ti-tags', '提取关键词', 'data-action', 'extract-keywords', function () {
                $.post(window.GV.ueditor_getwords_url, {content: editor.textContent.trim()}, function (response) {
                    var keywords = response && Array.isArray(response.arr) ? response.arr : [];
                    if (!keywords.length) {
                        Theme.dialog.msg((response && response.msg) || '未提取到关键词', 'error');
                        return;
                    }
                    document.querySelectorAll('.form-tags').forEach(function (input) {
                        var event = new Event('cms:add-tags', {bubbles: true});
                        event.values = keywords;
                        input.dispatchEvent(event);
                    });
                    Theme.dialog.msg('关键词已提取', 'success');
                }, 'json');
            });
        }
    }

    function fillCitySelect(select, items, placeholder, selected) {
        select.innerHTML = '';
        var blank = document.createElement('option');
        blank.value = '';
        blank.textContent = placeholder;
        select.appendChild(blank);
        Object.keys(items || {}).forEach(function (name) {
            var option = document.createElement('option');
            option.value = name;
            option.textContent = name;
            option.selected = name === selected;
            select.appendChild(option);
        });
        select.value = selected || '';
    }

    function initCity(input) {
        if (input.getAttribute('data-city-ready')) return;
        input.setAttribute('data-city-ready', '1');
        var areaData = (window.GV && window.GV.area_data) || {};
        var selected = String(input.value || '').split('/').map(function (name) { return name.trim(); });
        var shell = document.createElement('div');
        shell.className = 'cms-city-selects';
        input.parentNode.insertBefore(shell, input);
        shell.appendChild(input);
        var province = document.createElement('select');
        var city = document.createElement('select');
        var district = document.createElement('select');
        province.className = 'form-select cms-city-province';
        city.className = 'form-select cms-city-city';
        district.className = 'form-select cms-city-district';
        province.setAttribute('aria-label', '省');
        city.setAttribute('aria-label', '市');
        district.setAttribute('aria-label', '区县');
        shell.appendChild(province);
        shell.appendChild(city);
        shell.appendChild(district);

        function cities() {
            return areaData[province.value] && areaData[province.value].items || {};
        }
        function districts() {
            var item = cities()[city.value];
            return item && item.items || {};
        }
        function sync() {
            input.value = [province.value, city.value, district.value].filter(Boolean).join('/');
            input.dispatchEvent(new Event('change', {bubbles: true}));
        }
        function fillCities(value) {
            fillCitySelect(city, cities(), '请选择市', value);
        }
        function fillDistricts(value) {
            fillCitySelect(district, districts(), '请选择区县', value);
        }
        fillCitySelect(province, areaData, '请选择省', selected[0]);
        fillCities(selected[1]);
        fillDistricts(selected[2]);
        province.addEventListener('change', function () {
            fillCities('');
            fillDistricts('');
            sync();
        });
        city.addEventListener('change', function () {
            fillDistricts('');
            sync();
        });
        district.addEventListener('change', sync);
    }

    CmsFields.init = function () {
        document.querySelectorAll('.fieldlist').forEach(initFieldlist);
        document.querySelectorAll('.form-selects').forEach(initSelects);
        document.querySelectorAll('.selectpage').forEach(initSelectpage);
        document.querySelectorAll('.form-tags').forEach(initTags);
        document.querySelectorAll('.webUpload').forEach(renderUpload);
        document.querySelectorAll('.cms-color-input').forEach(initColor);
        document.querySelectorAll('.js-ueditor').forEach(initRichText);
        document.querySelectorAll('.cms-city').forEach(initCity);
    };

    CmsFields.escapeAttr = escapeAttr;
    CmsFields.renderUpload = renderUpload;
    Theme.CmsFields = CmsFields;
})(window, document);
