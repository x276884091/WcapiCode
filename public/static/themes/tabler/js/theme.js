/* Tabler 主题原生交互组件。 */
(function (window, document) {
    'use strict';

    var $ = window.jQuery;
    var instances = {};
    var dialogs = [];
    var dialogSequence = 0;

    /* —— 共享弹层默认规格（唯一真源）——
       宽 960px、高随内容自适应：弹层内页是完整表单/详情面板，card-body 还要吃掉左右各 20px，
       窄弹层会让字段多的页面挤成一条窄列。模板可用 data-width / data-height 逐个覆盖
       （只有一两个字段的弹层收窄到 560px，二维码类 360px，详情类 900px）。
       主题内部任何调用点都不得再硬编 px 尺寸，一律引用这个常量。 */
    var DIALOG_DEFAULT_AREA = ['960px', 'auto'];

    if (!$) {
        window.Theme = {ready: function (callback) { callback(); }};
        return;
    }

    var Theme = {
        $: $,
        util: {
            formatDate: function (timestamp, pattern) {
                var number = Number(timestamp);
                if (number < 100000000000) number *= 1000;
                var date = new Date(number);
                if (isNaN(date.getTime())) return '';
                var pad = function (value) { return String(value).padStart(2, '0'); };
                var values = {
                    yyyy: date.getFullYear(), MM: pad(date.getMonth() + 1), dd: pad(date.getDate()),
                    HH: pad(date.getHours()), mm: pad(date.getMinutes()), ss: pad(date.getSeconds())
                };
                return String(pattern || 'yyyy-MM-dd HH:mm').replace(/yyyy|MM|dd|HH|mm|ss/g, function (key) {
                    return values[key];
                });
            },
            toDateString: function (timestamp, pattern) {
                // 兼容 layui.util.toDateString 调用签名：pay 列表模板传入 data.addtime*1000（毫秒），
                // formatDate 已能处理秒/毫秒，这里直接委托，缺失该方法会让表格 render 抛 TypeError 卡在“加载中…”。
                return Theme.util.formatDate(timestamp, pattern);
            },
            escape: function (value) {
                return $('<div/>').text(value == null ? '' : value).html();
            },
            event: function (attribute, events) {
                $(document).on('click', '[' + attribute + ']', function () {
                    var handler = events[$(this).attr(attribute)];
                    if (handler) handler.call(this, this);
                });
            },
            param: function (url) {
                var result = {};
                var query = String(url || '').split('?')[1] || '';
                query.split('&').forEach(function (item) {
                    if (!item) return;
                    var pair = item.split('=');
                    result[decodeURIComponent(pair[0])] = decodeURIComponent((pair[1] || '').replace(/\+/g, ' '));
                });
                return result;
            }
        }
    };

    Theme.ready = function (callback) {
        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', callback);
        else callback();
    };

    function notice(message, type, callback) {
        if (type && typeof type === 'object') {
            type = Number(type.icon) === 1 ? 'success' : Number(type.icon) === 2 ? 'error' : 'info';
        }
        var holder = document.getElementById('themeNoticeStack');
        if (!holder) {
            holder = document.createElement('div');
            holder.id = 'themeNoticeStack';
            holder.className = 'notice-stack';
            holder.setAttribute('aria-live', 'polite');
            document.body.appendChild(holder);
        }
        var item = document.createElement('div');
        item.className = 'theme-toast ' + (type || 'info');
        item.setAttribute('role', type === 'error' ? 'alert' : 'status');
        item.textContent = message || '操作完成';
        holder.appendChild(item);
        // 提示统一在页面正中停留 3 秒（位置见 theme.css 的 .notice-stack），不区分成功与失败
        window.setTimeout(function () {
            item.remove();
            if (callback) callback();
        }, 3000);
        return ++dialogSequence;
    }

    function closeDialog(id) {
        var index = -1;
        if (typeof id === 'number') index = dialogs.findIndex(function (entry) { return entry.id === id; });
        else if (id && id.element) index = dialogs.indexOf(id);
        if (index < 0) return false;
        var entry = dialogs.splice(index, 1)[0];
        if (typeof entry.cleanup === 'function') entry.cleanup();
        if (entry.element.parentNode) entry.element.remove();
        if (entry.options && typeof entry.options.end === 'function') entry.options.end();
        if (entry.returnFocus && document.contains(entry.returnFocus)) entry.returnFocus.focus();
        return true;
    }

    function closeAllDialogs() {
        dialogs.slice().forEach(function (entry) { closeDialog(entry.id); });
    }

    function openDialog(options) {
        options = options || {};
        var id = ++dialogSequence;
        var frameResizeObserver = null;
        var frameResizeHandler = null;
        var width = Array.isArray(options.area) ? options.area[0] : options.area;
        var height = Array.isArray(options.area) ? options.area[1] : 'auto';
        var element = document.createElement('div');
        element.className = 'theme-dialog-backdrop';
        element.dataset.dialogId = String(id);
        if (options.offset === 'rb') element.classList.add('theme-dialog-corner');
        element.innerHTML = '<section class="theme-dialog" role="dialog" aria-modal="true" aria-labelledby="themeDialogTitle' + id + '">' +
            '<header class="theme-dialog-header"><h3 id="themeDialogTitle' + id + '">' + Theme.util.escape(options.title || '提示') + '</h3>' +
            '<button type="button" class="btn btn-ghost btn-icon theme-dialog-close" aria-label="关闭"><i class="ti ti-x"></i></button></header>' +
            '<div class="theme-dialog-body"></div></section>';
        var panel = element.querySelector('.theme-dialog');
        if (options.maxWidth) panel.style.maxWidth = String(options.maxWidth).replace(/^(\d+)$/, '$1px');
        if (typeof width === 'string' && width.indexOf('%') > -1) panel.style.width = width;
        else panel.style.width = 'min(' + (parseInt(width, 10) || 520) + 'px, calc(100vw - 32px))';
        if (height && height !== 'auto') panel.style.height = height === '100%' ? 'calc(100vh - 32px)' : 'min(' + (parseInt(height, 10) || 600) + 'px, calc(100vh - 48px))';
        var body = element.querySelector('.theme-dialog-body');
        if (Number(options.type) === 2) {
            var frame = document.createElement('iframe');
            frame.className = 'theme-dialog-frame';
            frame.name = String(id);
            frame.src = options.content;
            frame.title = options.title || '内容窗口';
            body.classList.add('theme-dialog-body-frame');
            body.appendChild(frame);
            // 高度自适应：弹层没钉死高度时，等内页加载完按内容实际高度撑 iframe，
            // 避免「弹层下半截空白 + 内容区自己再出一条滚动条」。
            // 同时监听内容高度变化（切换字段显隐、校验报错等），否则只在首次 load
            // 定高，后续新增的字段会被裁掉。
            if (height === 'auto') {
                frame.addEventListener('load', function () {
                    try {
                        var doc = frame.contentDocument;
                        if (!doc || !doc.body) return;
                        // 表单内页的 body 带 min-height:100vh，按 scrollHeight 量会锁死成上一个高度，
                        // 改用内容主容器 .theme-dialog-form 的实际高度。
                        var contentRoot = doc.querySelector('.theme-dialog-form') || doc.body;
                        var syncFrameHeight = function () {
                            var contentHeight = contentRoot === doc.body
                                ? Math.max(doc.body.scrollHeight, doc.documentElement.scrollHeight)
                                : Math.ceil(contentRoot.getBoundingClientRect().height);
                            var cap = window.innerHeight - 120;
                            frame.style.height = Math.max(120, Math.min(contentHeight, cap)) + 'px';
                            body.style.overflow = contentHeight > cap ? 'auto' : 'hidden';
                        };
                        syncFrameHeight();
                        if (window.ResizeObserver) {
                            if (frameResizeObserver) frameResizeObserver.disconnect();
                            frameResizeObserver = new ResizeObserver(syncFrameHeight);
                            frameResizeObserver.observe(contentRoot);
                        }
                        if (frameResizeHandler) window.removeEventListener('resize', frameResizeHandler);
                        frameResizeHandler = syncFrameHeight;
                        window.addEventListener('resize', frameResizeHandler);
                    } catch (ignore) { /* 跨域内页读不到高度，保持 min-height 兜底 */ }
                });
            }
        } else {
            body.innerHTML = options.content || '';
        }
        document.body.appendChild(element);
        dialogs.push({id: id, element: element, options: options, returnFocus: document.activeElement, cleanup: function () {
            if (frameResizeObserver) frameResizeObserver.disconnect();
            if (frameResizeHandler) window.removeEventListener('resize', frameResizeHandler);
        }});
        element.querySelector('.theme-dialog-close').addEventListener('click', function () { closeDialog(id); });
        element.addEventListener('click', function (event) {
            if (event.target === element && options.shadeClose !== false) closeDialog(id);
        });
        // 焦点不要落在关闭按钮上：ghost 按钮的 focus ring 会在 × 外面画一圈方框。
        // 优先聚焦内容区第一个可交互元素；没有就把焦点给弹层容器本身。
        var focusable = body.querySelector('input, select, textarea, a[href], button:not(.theme-dialog-close)');
        if (focusable) focusable.focus();
        else { panel.setAttribute('tabindex', '-1'); panel.focus(); }
        if (typeof options.success === 'function') options.success($(element), id);
        return id;
    }

    function confirmAction(message, options, callback) {
        if (typeof options === 'function') { callback = options; options = {}; }
        options = options || {};
        var buttons = options.btn || ['确定', '取消'];
        return openDialog({
            title: options.title || '请确认', type: 1, shadeClose: false,
            content: '<div class="theme-confirm"><p>' + Theme.util.escape(message) + '</p><div class="theme-confirm-actions">' +
                '<button type="button" class="btn btn-primary" data-confirm="yes">' + Theme.util.escape(buttons[0]) + '</button>' +
                '<button type="button" class="btn btn-outline-secondary" data-confirm="no">' + Theme.util.escape(buttons[1]) + '</button></div></div>',
            success: function (layero, id) {
                layero.on('click', '[data-confirm]', function () {
                    var accepted = $(this).attr('data-confirm') === 'yes';
                    closeDialog(id);
                    if (accepted && callback) callback(id);
                });
            }
        });
    }

    function promptAction(options, callback) {
        options = options || {};
        return openDialog({
            title: options.title || '请输入', type: 1, shadeClose: false,
            content: '<div class="theme-confirm"><label class="form-label" for="themePromptInput">' + Theme.util.escape(options.title || '请输入') + '</label>' +
                '<input id="themePromptInput" class="form-control" type="' + (Number(options.formType) === 1 ? 'password' : 'text') + '" maxlength="' + (options.maxlength || 100) + '">' +
                '<div class="theme-confirm-actions"><button type="button" class="btn btn-primary" data-prompt="yes">确定</button><button type="button" class="btn btn-outline-secondary" data-prompt="no">取消</button></div></div>',
            success: function (layero, id) {
                var input = layero.find('#themePromptInput').trigger('focus');
                function finish(accepted) {
                    var value = input.val();
                    closeDialog(id);
                    if (accepted && callback) callback(value, id);
                }
                layero.on('click', '[data-prompt]', function () { finish($(this).attr('data-prompt') === 'yes'); });
                input.on('keydown', function (event) { if (event.key === 'Enter') finish(true); });
            }
        });
    }

    Theme.dialog = {
        msg: notice,
        confirm: confirmAction,
        prompt: promptAction,
        open: openDialog,
        close: closeDialog,
        closeAll: closeAllDialogs,
        load: function () {
            var id = ++dialogSequence;
            var element = document.createElement('div');
            element.className = 'theme-loading';
            element.dataset.dialogId = String(id);
            element.setAttribute('role', 'status');
            element.setAttribute('aria-live', 'polite');
            element.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span><span>处理中…</span>';
            document.body.appendChild(element);
            dialogs.push({id: id, element: element, options: {}, kind: 'loading'});
            return id;
        },
        getFrameIndex: function () { return window.name || ''; },
        photos: function (options) {
            var image = options.photos && options.photos.data && options.photos.data[0];
            if (image) openDialog({title: options.photos.title || image.alt || '图片预览', type: 1, area: ['90%', '90%'], content: '<img src="' + Theme.util.escape(image.src) + '" alt="' + Theme.util.escape(image.alt || '') + '" style="display:block;max-width:100%;height:auto;margin:0 auto;">'});
        },
        alert: function (message, options, callback) {
            if (typeof options === 'function') { callback = options; options = {}; }
            return openDialog({
                title: (options && options.title) || '提示', type: 1, content: '<div class="theme-confirm"><p>' + Theme.util.escape(message) + '</p>' +
                    '<div class="theme-confirm-actions"><button type="button" class="btn btn-primary">知道了</button></div></div>',
                success: function (layero, id) {
                    layero.on('click', '.btn', function () { closeDialog(id); if (callback) callback(id); });
                }
            });
        }
    };

    Theme.tabs = {
        init: function (filter) {
            var selector = filter ? '[data-tabs="' + filter + '"]' : '[data-tabs], .theme-tabs';
            if (typeof filter === 'string' && filter.charAt(0) !== '[' && !/^[.#]/.test(filter)) selector = filter;
            $(selector).each(function () {
                var root = $(this);
                if (root.data('tabsReady')) return;
                root.data('tabsReady', true);
                if (!root.find('.nav-link.active').length) root.find('.nav-link').first().addClass('active').attr('aria-selected', 'true');
                root.on('click', '.nav-link', function (event) {
                    var link = $(this);
                    var target = link.attr('data-target') || link.attr('href');
                    if (!target || target.charAt(0) !== '#' || !$(target).hasClass('tab-pane')) return;
                    event.preventDefault();
                    var nav = link.closest('.nav');
                    nav.find('.nav-link').removeClass('active').attr('aria-selected', 'false');
                    link.addClass('active').attr('aria-selected', 'true');
                    root.find('.tab-pane').removeClass('show active');
                    $(target).addClass('show active');
                    link.trigger('shown.bs.tab', [{index: nav.find('.nav-link').index(link), elem: this}]);
                    if (window.location.hash === target) history.replaceState(null, '', target);
                });
                var hash = window.location.hash;
                if (hash) root.find('.nav-link[data-target="' + hash + '"]').trigger('click');
            });
        },
        on: function (name, callback) {
            $(document).on('shown.bs.tab', '[data-tabs="' + name + '"] .nav-link', function (event, data) {
                callback(data || {index: 0, elem: this, event: event});
            });
        }
    };

    Theme.form = {
        listen: function (selector, success, failure, before) {
            if (typeof selector === 'function') {
                before = failure;
                failure = success;
                success = selector;
                selector = 'form[data-theme-form]';
            }
            selector = selector || 'form[data-theme-form]';
            $(document).on('submit', selector, function (event) {
                event.preventDefault();
                var form = $(this);
                form.find('[data-password-confirm]').each(function () {
                    var target = form.find($(this).attr('data-password-confirm'));
                    this.setCustomValidity(target.length && this.value === target.val() ? '' : '两次输入的密码不一致');
                });
                if (!form[0].checkValidity()) {
                    var firstInvalid = form[0].querySelector(':invalid');
                    if (firstInvalid) firstInvalid.reportValidity();
                    return false;
                }
                var submit = form.find('[type="submit"]').prop('disabled', true);
                var payload = form.serializeArray();
                if (typeof before === 'function') payload = before(payload) || payload;
                var hasFile = form.find('input[type="file"]').length > 0;
                $.ajax({
                    url: form.attr('action') || window.location.href,
                    type: form.attr('method') || 'POST',
                    data: hasFile ? new FormData(form[0]) : $.param(payload),
                    processData: !hasFile,
                    contentType: hasFile ? false : 'application/x-www-form-urlencoded; charset=UTF-8',
                    dataType: 'json'
                }).done(function (response) {
                    response = response || {};
                    if (response.code === 1 || response.code === '1') {
                        if (success) {
                            if (success.call(form[0], response) === false) return;
                        } else if (response.url) {
                            window.location.href = response.url;
                        } else {
                            Theme.dialog.msg(response.msg || '操作成功', 'success');
                        }
                    } else if (failure) {
                        failure.call(form[0], response);
                    } else {
                        Theme.dialog.msg(response.msg || '操作失败', 'error');
                    }
                }).fail(function () {
                    Theme.dialog.msg('网络异常，请稍后重试', 'error');
                }).always(function () { submit.prop('disabled', false); });
                return false;
            });
        }
    };

    function compileTemplate(source) {
        var token = /{{\s*([\s\S]*?)\s*}}/g;
        var render;
        return function (data) {
            if (!render) {
                var body = 'var output = "";\n';
                var cursor = 0;
                var depth = 0;
                var match;
                while ((match = token.exec(source))) {
                    body += 'output += ' + JSON.stringify(source.slice(cursor, match.index)) + ';\n';
                    var code = match[1].trim();
                    if (/^if\s/.test(code)) {
                        body += 'if (' + code.replace(/^if\s+/, '') + ') {\n';
                        depth++;
                    } else if (/^else\s+if\s/.test(code)) {
                        body += '} else if (' + code.replace(/^else\s+if\s+/, '') + ') {\n';
                    } else if (code === 'else') {
                        body += '} else {\n';
                    } else if (code === '/if') {
                        body += '}\n';
                        depth--;
                    } else if (/^(?:var|let|const)\s/.test(code)) {
                        body += code + ';\n';
                    } else {
                        body += 'output += ((' + code + ') == null ? "" : (' + code + '));\n';
                    }
                    cursor = token.lastIndex;
                }
                body += 'output += ' + JSON.stringify(source.slice(cursor)) + ';\nreturn output;';
                if (depth !== 0) throw new Error('模板条件标签未闭合');
                render = Function('d', 'with (d) {\n' + body + '\n}');
            }
            return render(data || {});
        };
    }

    Theme.template = compileTemplate;

    function renderCell(column, row) {
        var value = row[column.field];
        if (column.templet) {
            if (typeof column.templet === 'function') return column.templet(row);
            if (String(column.templet).charAt(0) === '#') {
                var source = document.querySelector(column.templet);
                return source ? compileTemplate(source.innerHTML)(row) : '';
            }
        }
        return Theme.util.escape(value);
    }

    function flatten(items) {
        // 只接受数组：toolbar/cols 都可能被写成 layui 风格的字符串（如 toolbar: '#toolbarDemo'），
        // 早先版本在 flatten 里直接 .reduce 会抛 TypeError，导致 render 在拼出卡片 HTML 前中断，
        // 页面上只剩一张空 div——数据表格整体消失且控制台外没有任何提示。字符串形态由下面单独处理。
        if (!Array.isArray(items)) return [];
        return items.reduce(function (result, item) {
            return result.concat(Array.isArray(item) ? flatten(item) : item);
        }, []);
    }

    /* 工具条按钮可选的弹层尺寸（width/height 允许写 900 或 '900px'），
       渲染成 data-width / data-height，与模板里的 data-open 走同一套取值契约。 */
    function dialogAreaAttributes(item) {
        function attribute(name, value) {
            if (value == null || value === '') return '';
            return ' data-' + name + '="' + Theme.util.escape(String(value).replace(/^(\d+(?:\.\d+)?)$/, '$1px')) + '"';
        }
        return attribute('width', item.width) + attribute('height', item.height);
    }

    Theme.table = {
        render: function (options) {
            var original = $(options.elem);
            if (!original.length) return null;
            var id = options.id || original.attr('id') || 'table_' + (++dialogSequence);
            if (instances[id]) {
                // 重复渲染同一个表：先把搬进卡片的筛选表单放回卡片前面，否则它会随旧卡片一起被删掉
                var previous = instances[id].element;
                previous.find('.table-filter > form').insertBefore(previous);
                previous.remove();
            }
            /* 卡片化表格（结构对齐上游会员中心 /member/developer/call-log）：
               .card > .card-header(标题 + 共 N 条) > 可选筛选 .card-body >
               .card-body.p-0 > .table-responsive > table.table.card-table > .card-footer 分页。
               数据契约不变：仍然是 AJAX 取 data/count，page/limit/sort/order/where 原样带过去。 */
            var target = $('<div class="card table-card" id="' + Theme.util.escape(id) + '"></div>').insertBefore(original);
            original.remove();
            var state = {page: 1, limit: options.page && options.page.limit || 20, sort: null, order: null, rows: [], selected: {}};
            var columns = flatten(options.cols);
            var toolbarItems = flatten(options.toolbar);
            var toolbar = '';
            toolbarItems.forEach(function (item) {
                if (item === 'refresh') toolbar += '<button type="button" class="btn btn-outline-secondary btn-sm" data-table-refresh><i class="ti ti-refresh"></i> 刷新</button>';
                else if (item === 'delete' && options.init && options.init.delete_url) toolbar += '<button type="button" class="btn btn-outline-danger btn-sm" data-table-delete><i class="ti ti-trash"></i> 删除</button>';
                else if (item && item.url) toolbar += '<button type="button" class="btn btn-primary btn-sm" data-table-open="' + Theme.util.escape(item.url) + '" data-title="' + Theme.util.escape(item.title || item.text) + '"' + dialogAreaAttributes(item) + '>' + Theme.util.escape(item.text || '操作') + '</button>';
            });
            // 元素不存在时 jQuery .html() 返回 undefined，字符串拼接会得到字面量 "undefined" 塞进卡片头
            if (typeof options.toolbar === 'string' && options.toolbar.charAt(0) === '#') toolbar += $(options.toolbar).html() || '';
            var head = columns.map(function (column) {
                if (column.type === 'checkbox') return '<th class="table-check"><input type="checkbox" data-table-check-all aria-label="全选"></th>';
                var sort = column.sort ? '<button type="button" class="table-sort" data-table-sort="' + Theme.util.escape(column.field) + '">' + Theme.util.escape(column.title || '') + ' <i class="ti ti-arrows-sort"></i></button>' : Theme.util.escape(column.title || '');
                // 操作列（toolbar）不吃 width：这里的 width 只会变成 min-width，而表格是 table-layout:auto，
                // 容器富余空间会被按比例摊给每一列，宽屏下操作列被撑到 286px 而按钮只占 134px，
                // 中间 140px 是纯空白。改由 .table-col-action 按按钮实际宽度收拢，空间还给真正装内容的列。
                if (column.toolbar) return '<th class="table-col-action">' + sort + '</th>';
                return '<th' + (column.width ? ' style="min-width:' + parseInt(column.width, 10) + 'px"' : '') + '>' + sort + '</th>';
            }).join('');
            target.html(
                '<div class="card-header">'
                + (options.title ? '<h3 class="card-title">' + Theme.util.escape(options.title) + '</h3>' : '')
                + '<div class="card-actions table-toolbar">'
                + (toolbar ? '<div class="table-toolbar-actions">' + toolbar + '</div>' : '')
                + '<span class="table-toolbar-status text-secondary small" aria-live="polite"></span>'
                + '</div></div>'
                + '<div class="card-body p-0"><div class="table-responsive">'
                + '<table class="table table-vcenter card-table table-striped"><thead><tr>' + head + '</tr></thead><tbody></tbody></table>'
                + '</div></div>'
                + '<div class="card-footer"><ul class="pagination m-0 ms-auto table-pagination"></ul></div>'
            );
            // 筛选表单（可选，options.filter 选择器）：搬进卡片 header 下方，复刻上游 call-log
            // 的「筛选条在卡片内」。表单节点仍留在文档里，requestData() 用同一选择器取值不受影响。
            var filterNode = options.filter ? $(options.filter).first() : null;
            if (filterNode && filterNode.length) {
                $('<div class="card-body table-filter"></div>')
                    .append(filterNode)
                    .insertAfter(target.find('.card-header'));
            }
            var body = target.find('tbody');
            var instance = {id: id, element: target, options: options, state: state, reload: load, update: load};
            instances[id] = instance;

            function requestData() {
                var params = Theme.util.param(options.url);
                params.page = state.page;
                params.limit = state.limit;
                if (state.sort) { params.sort = state.sort; params.order = state.order; }
                var where = typeof options.where === 'function' ? options.where() : options.where;
                params = $.extend(params, where || {});
                var filter = options.filter ? $(options.filter).serializeArray() : [];
                filter.forEach(function (item) { params[item.name] = item.value; });
                return params;
            }
            function load() {
                body.html('<tr><td colspan="' + columns.length + '" class="text-center py-4">加载中…</td></tr>');
                $.ajax({url: String(options.url || '').split('?')[0], type: options.method || 'GET', dataType: 'json', data: requestData()})
                    .done(function (response) {
                        if (!response || Number(response.code) !== 0) {
                            body.html('<tr><td colspan="' + columns.length + '" class="text-center py-4 text-danger">' + Theme.util.escape(response && response.msg || '加载失败') + '</td></tr>');
                            return;
                        }
                        var rows = Array.isArray(response.data) ? response.data : [];
                        state.rows = rows;
                        state.selected = {};
                        body.html(rows.length ? rows.map(function (row, rowIndex) {
                            return '<tr data-table-index="' + rowIndex + '">' + columns.map(function (column) {
                                if (column.type === 'checkbox') return '<td class="table-check"><input type="checkbox" data-table-check value="' + Theme.util.escape(row.id) + '" aria-label="选择记录"></td>';
                                var content = renderCell(column, row);
                                if (column.toolbar) {
                                    if (typeof column.toolbar === 'function') content = column.toolbar(row);
                                    else if (String(column.toolbar).charAt(0) === '#') {
                                        var source = document.querySelector(column.toolbar);
                                        content = source ? compileTemplate(source.innerHTML)(row) : '';
                                    }
                                    content = '<div class="table-row-actions">' + content + '</div>';
                                }
                                // 操作列的 td 也要打上 class：按钮在 td 里而不是 th 里，
                                // 只给 th 加的话 flex-wrap:nowrap 命不中，列会被压到单个按钮宽、按钮竖排堆叠。
                                return '<td' + (column.toolbar ? ' class="table-col-action"' : '') + '>' + content + '</td>';
                            }).join('') + '</tr>';
                        }).join('') : '<tr><td colspan="' + columns.length + '" class="table-empty"><i class="ti ti-database-off"></i><strong>暂无数据</strong><span>调整筛选条件后再试</span></td></tr>');
                        var count = Number(response.count || 0);
                        var pages = Math.max(1, Math.ceil(count / state.limit));
                        if (state.page > pages) { state.page = pages; return load(); }
                        target.find('.table-toolbar-status').text('共 ' + count + ' 条记录');
                        var pager = target.find('.table-pagination').empty();
                        var footer = target.find('.card-footer');
                        if (pages <= 1) { footer.hide(); }
                        else {
                            footer.show();
                            // 分页用 Tabler/Bootstrap 原生的 page-item + page-link（与上游 call-log 一致），
                            // 只是把 <a href="?..."> 换成 button + data-page，交互仍走 AJAX。
                            function pageItem(number, label, active, disabled) {
                                $('<li class="page-item' + (active ? ' active' : '') + (disabled ? ' disabled' : '') + '">'
                                    + '<button type="button" class="page-link"'
                                    + (number ? ' data-page="' + number + '"' : ' disabled')
                                    + '>' + label + '</button></li>').appendTo(pager);
                            }
                            var start = Math.max(2, state.page - 2);
                            var end = Math.min(pages - 1, start + 4);
                            start = Math.max(2, end - 4);
                            pageItem(state.page > 1 ? state.page - 1 : 0, '上一页', false, state.page <= 1);
                            pageItem(1, '1', state.page === 1, false);
                            if (start > 2) $('<li class="page-item disabled"><span class="page-link">…</span></li>').appendTo(pager);
                            for (var page = start; page <= end; page++) pageItem(page, page, page === state.page, false);
                            if (end < pages - 1) $('<li class="page-item disabled"><span class="page-link">…</span></li>').appendTo(pager);
                            pageItem(pages, pages, state.page === pages, false);
                            pageItem(state.page < pages ? state.page + 1 : 0, '下一页', false, state.page >= pages);
                        }
                    }).fail(function () {
                        body.html('<tr><td colspan="' + columns.length + '" class="text-center py-4 text-danger">加载失败，请重试</td></tr>');
                    });
                return instance;
            }
            target.on('click', '[data-page]', function () { state.page = Number($(this).attr('data-page')); load(); });
            target.on('click', '[data-table-refresh]', function () { state.page = 1; load(); });
            target.on('click', '[data-table-open]', function () {
                var trigger = $(this);
                Theme.dialog.open({
                    type: 2,
                    title: trigger.attr('data-title'),
                    area: [trigger.attr('data-width') || DIALOG_DEFAULT_AREA[0], trigger.attr('data-height') || DIALOG_DEFAULT_AREA[1]],
                    content: trigger.attr('data-table-open')
                });
            });
            target.on('click', '[data-table-sort]', function () {
                var field = $(this).attr('data-table-sort');
                state.order = state.sort === field && state.order === 'asc' ? 'desc' : 'asc';
                state.sort = field;
                state.page = 1;
                load();
            });
            target.on('change', '[data-table-check-all]', function () {
                var checked = this.checked;
                target.find('[data-table-check]').prop('checked', checked);
            });
            target.on('change', '[data-table-check]', function () {
                var row = state.rows[Number($(this).closest('tr').attr('data-table-index'))];
                if (row) state.selected[row.id] = this.checked ? row : null;
            });
            target.on('click', '[data-table-delete]', function () {
                var selected = Theme.table.checkStatus(id).data;
                if (!selected.length) return Theme.dialog.msg('请先选择要删除的记录', 'error');
                Theme.dialog.confirm('删除后无法恢复，确认删除选中的 ' + selected.length + ' 条记录？', function () {
                    $.post(options.init.delete_url, {ids: selected.map(function (row) { return row.id; })}, function (response) {
                        Theme.dialog.msg(response.msg || '操作完成', Number(response.code) === 1 ? 'success' : 'error');
                        if (Number(response.code) === 1) load();
                    }, 'json');
                });
            });
            target.on('click', '[data-table-event]', function () {
                var event = $(this).attr('data-table-event');
                var row = state.rows[Number($(this).closest('tr').attr('data-table-index'))];
                target.trigger('theme:table:' + event, [{elem: this, row: row, table: instance, id: id}]);
            });
            load();
            return instance;
        },
        reload: function (id, options) {
            var instance = instances[id || 'currentTable'];
            if (!instance) return;
            if (!options) return instance.reload();
            if (options.where !== undefined) instance.options.where = options.where;
            if (options.page && options.page.curr) instance.state.page = options.page.curr;
            if (options.page && options.page.limit) instance.state.limit = options.page.limit;
            if (options.sort !== undefined) instance.state.sort = options.sort;
            if (options.order !== undefined) instance.state.order = options.order;
            instance.reload();
        },
        checkStatus: function (id) {
            var instance = instances[id || 'currentTable'];
            var data = instance ? Object.keys(instance.state.selected).map(function (key) { return instance.state.selected[key]; }).filter(Boolean) : [];
            return {data: data, count: data.length};
        },
        on: function (filter, event, callback) {
            var parts = String(filter).match(/^(\w+)\(([^)]+)\)$/);
            var id = parts ? parts[2] : filter;
            $(document).on('theme:table:' + event, '#' + id, function (domEvent, data) { callback.call(data.elem, data); });
        }
    };

    Theme.copy = function (value) {
        if (navigator.clipboard) return navigator.clipboard.writeText(value);
        var input = document.createElement('textarea');
        input.value = value;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
        return Promise.resolve();
    };

    Theme.upload = {
        sequence: function (files, upload) {
            var results = [];
            return Array.prototype.slice.call(files || []).reduce(function (promise, file) {
                return promise.then(function () {
                    return Promise.resolve().then(function () { return upload(file); }).then(function (response) {
                        results.push({file: file, response: response});
                    }, function (error) {
                        results.push({file: file, error: error});
                    });
                });
            }, Promise.resolve()).then(function () { return results; });
        },
        render: function (options) {
            var picker = $(options.elem).addClass('theme-upload-picker');
            var inputId = options.inputId || ('theme-upload-input-' + (Theme.upload._seq = (Theme.upload._seq || 0) + 1));
            var input = $('<input type="file" class="theme-upload-input" id="' + inputId + '" accept="' + (options.type === 'file' ? '' : 'image/*') + '"' + (options.multiple ? ' multiple' : '') + '>').appendTo(picker);
            var label = picker.find('.theme-upload-label').length ? picker.find('.theme-upload-label') : $('<span class="theme-upload-label">选择文件</span>').appendTo(picker);
            input.on('change', function () {
                if (!this.files || !this.files.length) return;
                if (options.before) options.before();
                label.text('上传中…');
                Theme.upload.sequence(this.files, function (file) {
                    var form = new FormData();
                    form.append('file', file);
                    return $.ajax({url: options.url, type: 'POST', data: form, processData: false, contentType: false, dataType: 'json'});
                }).then(function (results) {
                    label.text('选择文件');
                    var succeeded = 0;
                    var failed = 0;
                    results.forEach(function (result) {
                        if (result.error || !result.response || !(result.response.url || result.response.path)) { failed++; return; }
                        succeeded++;
                        if (options.done) options.done(result.response);
                    });
                    if (!options.done && succeeded) Theme.dialog.msg('成功上传 ' + succeeded + ' 个文件', 'success');
                    if (failed) Theme.dialog.msg(failed + ' 个文件上传失败', 'error');
                });
                this.value = '';
            });
            return input[0];
        }
    };

    Theme.request = {
        post: function (options, success, failure) {
            return $.post(options.url, options.data || {}, function (response) {
                if (Number(response && response.code) === 1) {
                    if (success) success(response);
                    else Theme.dialog.msg(response.msg || '操作成功', 'success');
                } else {
                    if (failure) failure(response);
                    else Theme.dialog.msg(response && response.msg || '操作失败', 'error');
                }
            }, 'json').fail(function () { Theme.dialog.msg('网络异常，请稍后重试', 'error'); });
        }
    };

    document.addEventListener('keydown', function (event) {
        if (event.key !== 'Escape' || !dialogs.length) return;
        var top = dialogs[dialogs.length - 1];
        if (top.kind !== 'loading') closeDialog(top.id);
    });

    Theme.ready(function () {
        Theme.tabs.init();
        $(document).on('click', '[data-open], [data-dialog]', function (event) {
            var link = $(this);
            if (link.attr('target') === '_blank') return;
            event.preventDefault();
            var url = link.attr('data-open') || link.attr('data-dialog');
            var config = {};
            if (link.attr('data-options')) {
                try { config = Function('return (' + link.attr('data-options') + ')')(); } catch (error) { config = {}; }
            }
            // 内页是完整的表单/详情面板（card-body 还要吃掉左右各 20px），默认宽高见 DIALOG_DEFAULT_AREA。
            // 会员中心内容区本身有 1440px，窄弹层会让字段多的页面挤成一条窄列；
            // 确实只有一两个字段的弹层（绑定邮箱、操作密码、二维码）由模板用 data-width 显式收窄。
            Theme.dialog.open($.extend({
                type: link.attr('data-dialog-type') || 2,
                title: link.attr('data-title') || link.attr('title') || link.text().trim() || '详情',
                area: [link.attr('data-width') || DIALOG_DEFAULT_AREA[0], link.attr('data-height') || DIALOG_DEFAULT_AREA[1]],
                content: url
            }, config));
        });
        $(document).on('click', '[data-email-captcha]', function () {
            var button = $(this);
            if (button.prop('disabled') || button.data('captcha-opening')) return;
            var form = button.closest('form');
            var emailInput = form.find('input[name="email"]');
            if (!emailInput.length) emailInput = form.find('input[type="email"]');
            var email = $.trim(emailInput.val());
            var original = button.data('captcha-label') || button.text();
            button.data('captcha-label', original);
            if (!email) return Theme.dialog.msg('请先填写邮箱', 'error');
            if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return Theme.dialog.msg('请输入正确的邮箱地址', 'error');
            if (typeof AjCaptcha === 'undefined' || typeof AjCaptcha.open !== 'function') {
                return Theme.dialog.msg('安全验证组件加载失败，请刷新页面重试', 'error');
            }

            button.data('captcha-opening', true);
            var finished = false;
            function release() {
                button.data('captcha-opening', false);
            }
            function sendEmailCaptcha(verifyToken) {
                button.prop('disabled', true).text('发送中…');
                var data = {event: button.attr('data-event') || '', email: email, ems_verify: verifyToken};
                if (button.attr('data-type')) data.type = button.attr('data-type');
                $.post(button.attr('data-url'), data, function (response) {
                    if (Number(response.code) !== 1) {
                        button.prop('disabled', false).text(original);
                        return Theme.dialog.msg(response.msg || '发送失败', 'error');
                    }
                    Theme.dialog.msg(response.msg || '验证码已发送', 'success');
                    var seconds = Number(button.attr('data-countdown') || 120);
                    var timer = window.setInterval(function () {
                        seconds -= 1;
                        if (seconds <= 0) { window.clearInterval(timer); button.prop('disabled', false).text(original); }
                        else button.text(seconds + ' 秒后可发送');
                    }, 1000);
                }, 'json').fail(function () {
                    button.prop('disabled', false).text(original);
                    Theme.dialog.msg('网络异常，请重试', 'error');
                });
            }

            // 发码前强制弹出独立滑块验证，验证通过后才提交发码请求
            AjCaptcha.open({
                getUrl: button.attr('data-captcha-get') || '/addons/ajcaptcha/get',
                checkUrl: button.attr('data-captcha-check') || '/addons/ajcaptcha/check',
                onSuccess: function (token) {
                    if (finished) return;
                    finished = true;
                    release();
                    sendEmailCaptcha(token);
                },
                onClose: function () {
                    if (finished) return;
                    finished = true;
                    release();
                }
            });
        });
        $(document).on('click', '[data-sidebar-toggle]', function () {
            var shell = document.querySelector('.app-shell');
            if (shell) shell.classList.toggle('sidebar-open');
        });
        /* 移动端站点导航抽屉（移动端外壳：#siteNavDrawer = .topright 面板） */
        function closeNavDrawer() {
            var drawer = document.getElementById('siteNavDrawer');
            if (!drawer || !drawer.classList.contains('open')) return;
            drawer.classList.remove('open');
            document.body.classList.remove('nav-open');
            $('[data-nav-toggle]').attr('aria-expanded', 'false').find('i').removeClass('ti-x').addClass('ti-menu-2');
        }
        $(document).on('click', '[data-nav-toggle]', function (event) {
            event.preventDefault();
            var drawer = document.getElementById('siteNavDrawer');
            if (!drawer) return;
            var opened = drawer.classList.toggle('open');
            document.body.classList.toggle('nav-open', opened);
            $(this).attr('aria-expanded', opened ? 'true' : 'false');
            $(this).find('i').toggleClass('ti-menu-2', !opened).toggleClass('ti-x', opened);
        });
        $(document).on('click', function (event) {
            if ($(event.target).closest('#siteNavDrawer, .nav-drawer, [data-nav-toggle]').length) return;
            closeNavDrawer();
        });
        $(document).on('click', '.nav-drawer a, #siteNavDrawer .navlist a, #siteNavDrawer .user a', function () { closeNavDrawer(); });
        $(document).on('keyup', function (event) {
            if (event.key === 'Escape') closeNavDrawer();
        });
        /* WAP 手机端导航（结构与上游 cms/wap/base.html 一致：#wapMenuBtn + #wapNav 下拉） */
        function closeWapNav() {
            var nav = document.getElementById('wapNav');
            if (!nav || !nav.classList.contains('open')) return;
            nav.classList.remove('open');
            var btn = document.getElementById('wapMenuBtn');
            if (btn) {
                btn.setAttribute('aria-expanded', 'false');
                $(btn).find('i').removeClass('fa-times').addClass('fa-bars');
            }
        }
        $(document).on('click', '#wapMenuBtn', function (event) {
            event.preventDefault();
            var nav = document.getElementById('wapNav');
            if (!nav) return;
            var opened = nav.classList.toggle('open');
            $(this).attr('aria-expanded', opened ? 'true' : 'false');
            $(this).find('i').toggleClass('fa-bars', !opened).toggleClass('fa-times', opened);
        });
        $(document).on('click', function (event) {
            if ($(event.target).closest('#wapNav, #wapMenuBtn').length) return;
            closeWapNav();
        });
        $(document).on('click', '.app-menu > li > a[data-menu-toggle]', function (event) {
            event.preventDefault();
            $(this).parent().toggleClass('active');
        });
        $(document).on('click', '[data-theme-copy]', function () {
            var value = $(this).attr('data-theme-copy');
            if ($(this).is('input')) value = $(this).val();
            Theme.copy(value).then(function () { Theme.dialog.msg('已复制', 'success'); });
        });
        $(document).on('click', '[data-theme-confirm]', function (event) {
            var link = $(this);
            event.preventDefault();
            Theme.dialog.confirm(link.attr('data-theme-confirm') || '确认执行此操作？', {title: link.attr('data-title') || '请确认'}, function () {
                window.location.href = link.attr('href') || link.attr('data-url');
            });
            return false;
        });
        $(document).on('click', '[data-image]', function () {
            Theme.dialog.photos({photos: {title: $(this).attr('alt'), data: [{src: $(this).attr('src'), alt: $(this).attr('alt')}]}});
        });
        $(document).on('click', '.toggle-pwd', function () {
            var target = $($(this).attr('data-target'));
            target.attr('type', target.attr('type') === 'password' ? 'text' : 'password');
            $(this).find('i').toggleClass('ti-eye ti-eye-off');
        });
    });

    window.Theme = Theme;
})(window, document);
