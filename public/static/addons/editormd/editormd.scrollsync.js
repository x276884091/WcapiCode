/**
 * Editor.md 内容感知滚动同步插件
 *
 * 解决的问题：
 *   Editor.md 原生滚动同步为简单的"百分比对齐"（编辑区滚动 X%，预览区也滚动 X%）。
 *   但 Markdown 源码中图片/视频仅占一行文本，预览中却渲染为大面积媒体元素，
 *   导致百分比对齐时编辑区与预览区内容严重错位。
 *
 * 实现方案：
 *   1. 将 Markdown 源码解析为块级结构（标题/段落/代码块/列表/引用/表格/HTML块等），
 *      记录每个块的源码行号范围；
 *   2. 将源码块与预览区渲染出的顶层 DOM 元素按 顺序 + 类型 + 内容特征 配对；
 *   3. 滚动时定位当前视口所在的块，在块内按行高比例插值，
 *      精确滚动到预览区对应元素的相应位置（反向同理）。
 *
 * 兼容性：
 *   - 覆盖 editormd.fn.bindScrollEvent，保留 onscroll / onpreviewscroll 回调；
 *   - syncScrolling 为 false 时不生效；为 "single" 时仅 编辑区→预览 单向；
 *   - 沿用官方 mouseover/mouseout 绑定模式，天然避免双向循环触发；
 *   - 内容变化 / 图片加载完成 / watch 切换 / 全屏切换 / 窗口缩放后自动重建块映射。
 *
 * 用法：在 editormd.min.js 之后、编辑器实例化之前引入本文件即可，无需其他配置。
 */
;(function($) {
    'use strict';

    if (typeof editormd === 'undefined' || !editormd.fn) {
        return;
    }

    // ======================== Markdown 块级解析器 ========================

    var RE_HEADING    = /^ {0,3}#{1,6}\s/;
    var RE_FENCE_OPEN = /^\s*(`{3,}|~{3,})/;
    var RE_TOC        = /^\s*\[[Tt][Oo][Cc]\]\s*$/;
    var RE_PAGEBREAK  = /^\s*\[={8,}\]\s*$/;
    var RE_HR         = /^\s*([-*_])(\s*\1){2,}\s*$/;
    var RE_QUOTE      = /^ {0,3}>/;
    var RE_LIST_ITEM  = /^\s*(?:[-*+]|\d{1,9}[.)])\s+/;
    var RE_TABLE_SEP  = /^\s*\|?\s*:?-{2,}:?\s*(?:\|\s*:?-{2,}:?\s*)*\|?\s*$/;
    var RE_HTML_OPEN  = /^\s*<\/?(?:video|div|section|article|iframe|table|form|details|figure|header|footer|nav|aside|p|audio|embed|object)(?:\s|>)/i;

    /**
     * 将 Markdown 文本解析为块级结构数组
     * @param {string} text Markdown 源码
     * @returns {Array<{type:string, startLine:number, endLine:number, text:string}>}
     */
    function parseBlocks(text) {
        var lines = text.split('\n');
        var total = lines.length;
        var blocks = [];
        var i, j, line, l, m;

        function push(type, start, end) {
            blocks.push({
                type: type,
                startLine: start,
                endLine: end,
                text: lines.slice(start, end + 1).join('\n')
            });
        }

        function isBlank(str) {
            return /^\s*$/.test(str);
        }

        i = 0;
        while (i < total) {
            line = lines[i];

            // 空行：块间分隔，跳过
            if (isBlank(line)) { i++; continue; }

            // 围栏代码块 ``` / ~~~
            m = line.match(RE_FENCE_OPEN);
            if (m) {
                var fenceChar = m[1].charAt(0);
                var fenceLen  = m[1].length;
                var closeRe   = new RegExp('^\\s*' + (fenceChar === '`' ? '`' : '~') + '{' + fenceLen + ',}\\s*$');
                j = i + 1;
                while (j < total && !closeRe.test(lines[j])) { j++; }
                push('code', i, Math.min(j, total - 1));
                i = j + 1;
                continue;
            }

            // ATX 标题
            if (RE_HEADING.test(line)) { push('heading', i, i); i++; continue; }

            // [TOC] 目录标记
            if (RE_TOC.test(line)) { push('toc', i, i); i++; continue; }

            // 分页符 [========]
            if (RE_PAGEBREAK.test(line)) { push('hr', i, i); i++; continue; }

            // 水平线 --- / *** / ___
            if (RE_HR.test(line)) { push('hr', i, i); i++; continue; }

            // 引用块（含懒延续行）
            if (RE_QUOTE.test(line)) {
                j = i + 1;
                while (j < total) {
                    l = lines[j];
                    if (RE_QUOTE.test(l)) { j++; continue; }
                    if (!isBlank(l) && !RE_HEADING.test(l) && !RE_FENCE_OPEN.test(l) && !RE_LIST_ITEM.test(l)) { j++; continue; }
                    break;
                }
                push('blockquote', i, j - 1);
                i = j;
                continue;
            }

            // 列表：连续列表项（含缩进子行/嵌套列表）归为一块，对应预览单个 ul/ol
            if (RE_LIST_ITEM.test(line)) {
                j = i + 1;
                while (j < total) {
                    l = lines[j];
                    if (isBlank(l)) {
                        // 松散列表：空行后仍是列表项则继续
                        if (j + 1 < total && RE_LIST_ITEM.test(lines[j + 1])) { j++; continue; }
                        break;
                    }
                    if (RE_LIST_ITEM.test(l) || /^\s{2,}\S/.test(l)) { j++; continue; }
                    break;
                }
                push('list', i, j - 1);
                i = j;
                continue;
            }

            // 表格：当前行含 | 且下一行为分隔行
            if (line.indexOf('|') !== -1 && i + 1 < total && RE_TABLE_SEP.test(lines[i + 1])) {
                j = i + 2;
                while (j < total && lines[j].indexOf('|') !== -1 && !isBlank(lines[j])) { j++; }
                push('table', i, j - 1);
                i = j;
                continue;
            }

            // HTML 块级标签（<video>、<div> 等，支持多行闭合）
            if (RE_HTML_OPEN.test(line)) {
                m = line.match(/<\/?([a-zA-Z][a-zA-Z0-9]*)/);
                var tagName = m ? m[1].toLowerCase() : '';
                if (line.indexOf('</' + tagName) !== -1 || /\/>\s*$/.test(line)) {
                    // 单行闭合
                    push('html', i, i);
                    i++;
                } else {
                    var closeTagRe = new RegExp('<\\/' + tagName + '\\s*>', 'i');
                    j = i + 1;
                    while (j < total && !closeTagRe.test(lines[j])) { j++; }
                    push('html', i, Math.min(j, total - 1));
                    i = j + 1;
                }
                continue;
            }

            // 普通段落：消耗至空行或下一个块级结构起点
            j = i + 1;
            while (j < total) {
                l = lines[j];
                if (isBlank(l)) break;
                if (RE_HEADING.test(l) || RE_FENCE_OPEN.test(l) || RE_TOC.test(l) ||
                    RE_PAGEBREAK.test(l) || RE_HR.test(l) || RE_QUOTE.test(l) ||
                    RE_LIST_ITEM.test(l) || RE_HTML_OPEN.test(l)) break;
                if (l.indexOf('|') !== -1 && j + 1 < total && RE_TABLE_SEP.test(lines[j + 1])) break;
                j++;
            }
            push('paragraph', i, j - 1);
            i = j;
        }

        return blocks;
    }

    // ======================== 源码块 ↔ 预览元素配对 ========================

    /** 块类型 → 兼容的预览元素标签（null 表示兜底类型，兼容任何元素） */
    var TYPE_TAGS = {
        heading:    { h1: 1, h2: 1, h3: 1, h4: 1, h5: 1, h6: 1 },
        code:       { pre: 1 },
        blockquote: { blockquote: 1 },
        list:       { ul: 1, ol: 1 },
        table:      { table: 1 },
        hr:         { hr: 1 },
        paragraph:  null,
        html:       null,
        toc:        null
    };

    /** 判断源码块与预览元素类型是否兼容 */
    function typeCompatible(block, el) {
        var tag = el.tagName.toLowerCase();
        if (block.type === 'toc') {
            return (' ' + el.className + ' ').indexOf(' markdown-toc ') !== -1;
        }
        if (block.type === 'html') {
            var m = block.text.match(/<([a-zA-Z][a-zA-Z0-9]*)/);
            return !!m && m[1].toLowerCase() === tag;
        }
        var allowed = TYPE_TAGS[block.type];
        if (!allowed) return true;
        return !!allowed[tag];
    }

    /**
     * 构建块映射：源码块 ↔ 预览顶层元素，并缓存各元素相对预览容器内容顶部的偏移
     * @returns {Array<{block:Object, el:Element, offset:number, height:number}>}
     */
    function buildMap(cm, $preview, container) {
        var blocks   = parseBlocks(cm.getValue());
        var children = container.children;
        var pairs    = [];
        var ei = 0, bi, k, found;

        for (bi = 0; bi < blocks.length; bi++) {
            if (ei >= children.length) break;

            // 向前探测最多 3 个元素，寻找类型兼容者（跳过如 <br> 之类的额外元素）
            found = -1;
            var maxLook = Math.min(ei + 3, children.length);
            for (k = ei; k < maxLook; k++) {
                if (typeCompatible(blocks[bi], children[k])) { found = k; break; }
            }
            if (found === -1) found = ei; // 找不到兼容元素则强制对齐（容忍渲染差异）

            pairs.push({ block: blocks[bi], el: children[found], offset: 0, height: 0 });
            ei = found + 1;
        }

        // 缓存偏移量（滚动时直接使用，避免频繁布局计算）
        cacheOffsets($preview, container, pairs);

        return pairs;
    }

    /** 计算并缓存各配对元素相对预览容器内容顶部的偏移与高度 */
    function cacheOffsets($preview, container, pairs) {
        var previewEl = $preview[0];
        var cRect   = previewEl.getBoundingClientRect();
        var scrollT = previewEl.scrollTop;
        var pad     = parseFloat($.css(container, 'padding-top')) || 0;
        for (var i = 0; i < pairs.length; i++) {
            var eRect = pairs[i].el.getBoundingClientRect();
            pairs[i].offset = eRect.top - cRect.top + scrollT - pad;
            pairs[i].height = pairs[i].el.offsetHeight || 0;
        }
    }

    // ======================== 覆盖 bindScrollEvent ========================

    editormd.fn.bindScrollEvent = function() {
        var _this      = this;
        var settings   = this.settings;
        var cm         = this.cm;
        var $preview   = this.preview;              // .editormd-preview 滚动容器
        var container  = this.previewContainer[0];  // .editormd-preview-container

        if (!settings.syncScrolling) return this;
        if (!cm || !$preview || !$preview.length || !container) return this;

        var map      = [];   // 块映射缓存
        var mapTimer = null;

        function rebuildMap() {
            if (!settings.watch) { map = []; return; }
            map = buildMap(cm, $preview, container);
            // 图片加载完成后高度变化 → 重建偏移缓存
            $(container).find('img').off('load.scrollsync').on('load.scrollsync', scheduleRebuild);
        }

        function scheduleRebuild() {
            clearTimeout(mapTimer);
            mapTimer = setTimeout(rebuildMap, 300);
        }

        // 内容变化后延迟重建（等待预览重新渲染，Editor.md 默认 delay=300ms 后调用 save() 渲染）
        // 注意：CodeMirror 5 内部事件系统不支持命名空间，必须使用原生事件名
        cm.on('change', function() {
            clearTimeout(mapTimer);
            mapTimer = setTimeout(rebuildMap, 600);
        });

        // watch 模式切换时重建
        var _origOnwatch = settings.onwatch;
        settings.onwatch = function() {
            if (_origOnwatch) _origOnwatch.apply(this, arguments);
            setTimeout(rebuildMap, 100);
        };

        // 编辑器全屏切换时重建（宽度变化导致换行/元素高度变化）
        var _origOnfullscreen = settings.onfullscreen;
        settings.onfullscreen = function() {
            if (_origOnfullscreen) _origOnfullscreen.apply(this, arguments);
            setTimeout(rebuildMap, 300);
        };
        var _origOnfullscreenExit = settings.onfullscreenExit;
        settings.onfullscreenExit = function() {
            if (_origOnfullscreenExit) _origOnfullscreenExit.apply(this, arguments);
            setTimeout(rebuildMap, 300);
        };

        // 窗口缩放导致换行变化 → 重建
        $(window).on('resize.scrollsync', scheduleRebuild);

        /** 获取编辑器精确滚动位置（行号，含小数部分） */
        function editorPreciseLine() {
            var info    = cm.getScrollInfo();
            var line    = cm.lineAtHeight(info.top, 'local');
            var lineTop = cm.heightAtLine(line, 'local');
            var handle  = cm.getLineHandle(line);
            var h       = (handle && handle.height > 0) ? handle.height : 20;
            var frac    = (info.top - lineTop) / h;
            return line + Math.max(0, Math.min(1, frac));
        }

        /** 二分查找：定位包含指定行（可为小数）的块索引 */
        function findBlockIndex(line) {
            if (!map.length) return -1;
            if (line <= map[0].block.startLine) return 0;
            var lo = 0, hi = map.length - 1, mid;
            while (lo < hi) {
                mid = (lo + hi + 1) >> 1;
                if (map[mid].block.startLine <= line) lo = mid;
                else hi = mid - 1;
            }
            return lo;
        }

        // ---------- 编辑区 → 预览 ----------
        function syncEditorToPreview(evt) {
            if (!settings.watch) return;
            if (!map.length) rebuildMap();
            if (!map.length) return;

            var info = cm.getScrollInfo();
            // 注意：CodeMirror 5 的 getScrollInfo() 用 height 字段表示内容总高度（并非 scrollHeight）
            var cmMaxScroll = (info.height != null ? info.height : info.scrollHeight) - info.clientHeight;

            // 边界：顶部 / 底部直接对齐
            if (info.top <= 0) {
                $preview.scrollTop(0);
                if (settings.onscroll) settings.onscroll.call(_this, evt);
                return;
            }
            if (info.top >= cmMaxScroll - 2) {
                $preview.scrollTop($preview[0].scrollHeight);
                if (settings.onscroll) settings.onscroll.call(_this, evt);
                return;
            }

            var precise  = editorPreciseLine();
            var idx      = findBlockIndex(precise);
            var pair     = map[idx];
            var block    = pair.block;
            var blockLen = Math.max(1, block.endLine - block.startLine + 1);

            // 块内插值：当前行在块中的进度 → 预览元素内的对应高度位置
            var f = (precise - block.startLine) / blockLen;
            f = Math.max(0, Math.min(1, f));

            var target    = pair.offset + pair.height * f;
            var maxScroll = $preview[0].scrollHeight - $preview[0].clientHeight;
            $preview.scrollTop(Math.min(target, maxScroll));

            if (settings.onscroll) settings.onscroll.call(_this, evt);
        }

        // ---------- 预览 → 编辑区 ----------
        function syncPreviewToEditor(evt) {
            if (!settings.watch) return;
            if (!map.length) rebuildMap();
            if (!map.length) return;

            var scrollTop = $preview[0].scrollTop;
            var maxScroll = $preview[0].scrollHeight - $preview[0].clientHeight;

            // 边界：顶部 / 底部直接对齐
            if (scrollTop <= 0) {
                cm.scrollTo(null, 0);
                if (settings.onpreviewscroll) settings.onpreviewscroll.call(_this, evt);
                return;
            }
            if (scrollTop >= maxScroll - 2) {
                var info0 = cm.getScrollInfo();
                var cmMax0 = (info0.height != null ? info0.height : info0.scrollHeight) - info0.clientHeight;
                cm.scrollTo(null, cmMax0);
                if (settings.onpreviewscroll) settings.onpreviewscroll.call(_this, evt);
                return;
            }

            // 二分查找视口顶部所在的预览元素
            var idx = map.length - 1, lo = 0, hi = map.length - 1, mid;
            while (lo <= hi) {
                mid = (lo + hi) >> 1;
                if (map[mid].offset + map[mid].height > scrollTop) { idx = mid; hi = mid - 1; }
                else lo = mid + 1;
            }

            var pair  = map[idx];
            var block = pair.block;

            // 元素内插值：滚动位置在元素中的进度 → 块内对应行
            var f = (pair.height > 0) ? (scrollTop - pair.offset) / pair.height : 0;
            f = Math.max(0, Math.min(1, f));

            var targetLine = block.startLine + f * (block.endLine - block.startLine + 1);
            var floorLine  = Math.min(Math.floor(targetLine), cm.lastLine());
            var handle     = cm.getLineHandle(floorLine);
            var y = cm.heightAtLine(floorLine, 'local') + (targetLine - floorLine) * ((handle && handle.height) || 20);

            cm.scrollTo(null, y);

            if (settings.onpreviewscroll) settings.onpreviewscroll.call(_this, evt);
        }

        // ---------- 事件绑定 ----------
        // 沿用官方 mouseover/mouseout 模式：仅当鼠标悬停在某窗格时才绑定其滚动处理，
        // 程序化滚动另一窗格时其处理器未绑定，天然避免双向循环触发。
        var $scroller = $(cm.getScrollerElement());

        $scroller.on({
            'mouseover.scrollsync': function() { $scroller.on('scroll.scrollsync', syncEditorToPreview); },
            'mouseout.scrollsync':  function() { $scroller.off('scroll.scrollsync'); }
        });

        if (settings.syncScrolling !== 'single') {
            $preview.on({
                'mouseover.scrollsync': function() { $preview.on('scroll.scrollsync', syncPreviewToEditor); },
                'mouseout.scrollsync':  function() { $preview.off('scroll.scrollsync'); }
            });
        }

        // 初始构建一次映射（watch 模式下预览就绪后生效）
        setTimeout(rebuildMap, 800);

        return this;
    };

})(jQuery);
