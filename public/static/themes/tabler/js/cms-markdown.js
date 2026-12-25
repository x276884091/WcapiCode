/* Tabler 主题的 Markdown 字段运行时，按需加载 EditorMD。 */
(function (window, document) {
    'use strict';

    var $ = window.jQuery;
    var assetsPromise = null;
    var sequence = 0;
    var script = document.currentScript;
    var assetBase = script
        ? new URL('../../../addons/editormd/', script.src)
        : new URL('/static/addons/editormd/', window.location.href);

    function loadStyle(url) {
        return new Promise(function (resolve, reject) {
            var link = document.createElement('link');
            link.rel = 'stylesheet';
            link.href = url.href;
            link.onload = resolve;
            link.onerror = function () { reject(new Error('Markdown 样式加载失败')); };
            document.head.appendChild(link);
        });
    }

    function loadScript(url) {
        return new Promise(function (resolve, reject) {
            var element = document.createElement('script');
            element.src = url.href;
            element.onload = resolve;
            element.onerror = function () { reject(new Error('Markdown 脚本加载失败：' + url.pathname)); };
            document.body.appendChild(element);
        });
    }

    function asset(file) {
        return new URL(file, assetBase);
    }

    function ensureAssets() {
        if (assetsPromise) return assetsPromise;
        assetsPromise = loadStyle(asset('css/editormd.min.css'))
            .then(function () { return loadScript(asset('editormd.min.js')); })
            .then(function () { return loadScript(asset('editormd.scrollsync.js')); })
            .then(function () { return loadScript(asset('editor_image_plugin.js')); })
            .then(function () { return loadScript(asset('editor_media_plugin.js')); });
        return assetsPromise;
    }

    function addFormatConvertButton(instance) {
        var $menu = instance.editor.find('.editormd-menu');
        if (!$menu.length) return;
        $menu.append(
            '<li><a href="javascript:;" title="HTML→Markdown" unselectable="on">' +
            '<i class="fa fa-exchange" name="format-convert" unselectable="on"></i></a></li>'
        );
        $menu.find('a[title="HTML→Markdown"]').on('click', function () {
            var raw = instance.getValue();
            if (!/<[a-z][\s\S]*>/i.test(raw)) {
                window.Theme.dialog.msg('当前内容未检测到 HTML 标签，无需转换', 'info');
                return;
            }
            instance.setValue(htmlToMarkdown(raw));
            window.Theme.dialog.msg('格式转换完成', 'success');
        });
    }

    function initField(field) {
        if (!field.id) field.id = 'cms-markdown-' + (++sequence);
        if (typeof window.editormd !== 'function') {
            throw new Error('EditorMD 初始化失败');
        }
        var settings = window.GV || {};
        var instance = window.editormd(field.id, {
            height: 500,
            watch: settings.editormd_watch === true,
            searchReplace: true,
            toolbarAutoFixed: false,
            path: asset('lib/').href,
            codeFold: true,
            dialogLockScreen: false,
            imageUpload: true,
            imageUploadURL: settings.editormd_upload_url || settings.ueditor_upload_url || '',
            tex: true,
            flowChart: true,
            sequenceDiagram: true,
            taskList: true,
            // 禁用 emoji 解析：editormd 的 /:([\w+-]+):/ 会把 YYYY-MM-DD HH:MM:SS 的 :MM:、10:30-20:30 的 :30-20: 误判成表情短码拼成失效图片
            emoji: false,
            toc: true,
            tocm: true,
            atLink: true,
            pageBreak: true,
            htmlDecode: true,
            onload: function () {
                addFormatConvertButton(this);
                if (typeof window.EditorImagePlugin !== 'undefined') {
                    window.EditorImagePlugin.init(this, {uploadUrl: settings.editormd_upload_url || ''});
                }
                if (typeof window.EditorMediaPlugin !== 'undefined') {
                    window.EditorMediaPlugin.init(this, {
                        uploadUrl: settings.editormd_video_upload_url || ''
                    });
                }
            }
        });
        field.markdownInstance = instance;
    }

    function htmlToMarkdown(html) {
        var container = document.createElement('div');
        container.innerHTML = html;
        return walkNodes(container).replace(/\n{3,}/g, '\n\n').trim();
    }

    function walkNodes(parent) {
        var output = '';
        var nodes = parent.childNodes;
        for (var index = 0; index < nodes.length; index++) {
            var node = nodes[index];
            if (node.nodeType === 3) {
                output += node.textContent;
                continue;
            }
            if (node.nodeType !== 1) continue;
            var tag = node.tagName.toLowerCase();
            var inner = walkNodes(node).trim();

            switch (tag) {
                case 'h1': output += '\n\n# ' + inner + '\n\n'; break;
                case 'h2': output += '\n\n## ' + inner + '\n\n'; break;
                case 'h3': output += '\n\n### ' + inner + '\n\n'; break;
                case 'h4': output += '\n\n#### ' + inner + '\n\n'; break;
                case 'h5': output += '\n\n##### ' + inner + '\n\n'; break;
                case 'h6': output += '\n\n###### ' + inner + '\n\n'; break;
                case 'p':
                case 'div':
                case 'section':
                case 'article':
                    output += '\n\n' + inner + '\n\n';
                    break;
                case 'br': output += '\n'; break;
                case 'hr': output += '\n\n---\n\n'; break;
                case 'strong':
                case 'b': output += '**' + inner + '**'; break;
                case 'em':
                case 'i': output += '*' + inner + '*'; break;
                case 'del':
                case 's':
                case 'strike': output += '~~' + inner + '~~'; break;
                case 'u': output += inner; break;
                case 'sup': output += '^' + inner + '^'; break;
                case 'sub': output += '~' + inner + '~'; break;
                case 'a':
                    var href = node.getAttribute('href') || '';
                    var title = node.getAttribute('title') || '';
                    output += '[' + inner + '](' + href + (title ? ' "' + title + '"' : '') + ')';
                    break;
                case 'img':
                    var source = node.getAttribute('src') || '';
                    var alt = node.getAttribute('alt') || node.getAttribute('title') || '';
                    output += '![' + alt + '](' + source + ')';
                    break;
                case 'blockquote':
                    output += '\n\n' + inner.split('\n').map(function (line) {
                        return '> ' + line;
                    }).join('\n') + '\n\n';
                    break;
                case 'ul':
                case 'ol':
                    output += '\n\n' + convertList(node, tag === 'ol') + '\n\n';
                    break;
                case 'li': output += inner; break;
                case 'code':
                    output += node.parentNode && node.parentNode.tagName.toLowerCase() === 'pre'
                        ? inner
                        : '`' + inner + '`';
                    break;
                case 'pre':
                    var language = '';
                    var codeElement = node.querySelector('code');
                    if (codeElement) {
                        var className = codeElement.className || '';
                        var match = className.match(/language-(\w+)/);
                        if (match) language = match[1];
                        inner = codeElement.textContent;
                    }
                    output += '\n\n```' + language + '\n' + inner + '\n```\n\n';
                    break;
                case 'table': output += convertTable(node); break;
                default: output += inner;
            }
        }
        return output;
    }

    function convertList(listNode, ordered) {
        var items = [];
        var children = listNode.children;
        var number = 1;
        for (var index = 0; index < children.length; index++) {
            if (children[index].tagName.toLowerCase() !== 'li') continue;
            var prefix = ordered ? (number++) + '. ' : '- ';
            var nested = children[index].querySelector('ul, ol');
            if (nested) {
                var mainText = walkNodes(children[index]).replace(/\n[-\d].*[\n]?$/g, '').trim();
                var nestedMarkdown = convertList(nested, nested.tagName.toLowerCase() === 'ol');
                var nestedLines = nestedMarkdown.split('\n').map(function (line) {
                    return '  ' + line;
                });
                items.push(prefix + mainText + '\n' + nestedLines.join('\n'));
            } else {
                items.push(prefix + walkNodes(children[index]).trim());
            }
        }
        return items.join('\n');
    }

    function convertTable(tableNode) {
        var rows = tableNode.querySelectorAll('tr');
        if (!rows.length) return '';
        var markdown = [];
        for (var rowIndex = 0; rowIndex < rows.length; rowIndex++) {
            var cells = rows[rowIndex].querySelectorAll('th, td');
            var values = [];
            for (var cellIndex = 0; cellIndex < cells.length; cellIndex++) {
                values.push(walkNodes(cells[cellIndex]).trim().replace(/\|/g, '\\|').replace(/\n/g, ' '));
            }
            markdown.push('| ' + values.join(' | ') + ' |');
            if (rowIndex === 0) {
                markdown.push('| ' + values.map(function () { return '---'; }).join(' | ') + ' |');
            }
        }
        return markdown.join('\n');
    }

    window.Theme.CmsMarkdown = {
        init: function () {
            var fields = document.querySelectorAll('.js-editormd:not([data-markdown-ready])');
            if (!fields.length) return;
            Array.prototype.forEach.call(fields, function (field) {
                field.setAttribute('data-markdown-ready', '1');
            });
            ensureAssets().then(function () {
                Array.prototype.forEach.call(fields, initField);
            }).catch(function (error) {
                Array.prototype.forEach.call(fields, function (field) {
                    field.removeAttribute('data-markdown-ready');
                });
                window.Theme.dialog.msg(error.message || 'Markdown 编辑器加载失败', 'error');
            });
        }
    };

    $(function () {
        window.Theme.CmsMarkdown.init();
    });
})(window, document);
