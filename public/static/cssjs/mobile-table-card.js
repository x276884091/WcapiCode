/**
 * 移动端 layui 数据表格 → 卡片化通用脚本
 * 配套 CSS：/static/cssjs/mobile-table-card.css
 *
 * 依赖：jQuery（项目内 layui 已自带）
 *
 * 典型用法（在 layui table.render 配置的 done 回调中）：
 *
 *   done: function(res, curr, count){
 *       MobileTableCard.renderFromDone('#currentTable', res, function(d){
 *           // d 是单行数据，返回这张卡片的 HTML 字符串
 *           return '<div class="mtc-card">'
 *                + '  <div class="mtc-title"><a href="...">' + MobileTableCard.esc(d.title) + '</a></div>'
 *                + '  <div class="mtc-row"><span class="mtc-label">字段A：</span>' + d.fieldA + '</div>'
 *                + '</div>';
 *       });
 *   }
 *
 * 提供的工具方法：
 *   - isMobile()                   是否处于移动端断点（默认 ≤768px）
 *   - esc(str)                     HTML 转义
 *   - badges(text, colorMap, def)  把"A/B/C"形式的字符串渲染为彩色 layui-badge
 *   - renderFromDone(sel, res, fn) 在 done 回调中一行调用完成渲染
 */
(function(global, $){
    if(!$) { console && console.warn && console.warn('[MobileTableCard] jQuery is required'); return; }

    var MTC = {
        /** 移动端断点（可外部覆盖） */
        breakpoint: 768,

        isMobile: function(){
            return window.innerWidth <= this.breakpoint;
        },

        /** HTML 转义，避免 XSS / 属性截断 */
        esc: function(s){
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        },

        /**
         * 把 "A/B/C" 风格的字符串渲染成多个彩色 layui-badge
         * @param {string} text       原始文本，用 "/" 分隔
         * @param {object|function} colorMap  对象 {标签:'layui-bg-xx'} 或函数 (label)=>'layui-bg-xx'
         * @param {string} defaultColor 默认色，缺省 'layui-bg-black'
         * @returns {string} HTML
         */
        badges: function(text, colorMap, defaultColor){
            var arr = String(text || '').split('/').filter(function(x){ return x; });
            if(!arr.length) return '';
            defaultColor = defaultColor || 'layui-bg-black';
            var html = '';
            for(var i = 0; i < arr.length; i++){
                var label = arr[i];
                var color = (typeof colorMap === 'function')
                    ? (colorMap(label) || defaultColor)
                    : ((colorMap && colorMap[label]) || defaultColor);
                html += '<span class="layui-badge ' + color + '" style="margin-right:3px;">'
                     + this.esc(label) + '</span>';
            }
            return html;
        },

        /**
         * 在 layui table 的 done 回调中渲染移动端卡片列表
         * @param {string} tableSelector  layui 表格元素选择器（如 '#currentTable'）
         * @param {object} res            done 回调中的 res（含 res.data）
         * @param {function} cardBuilder  (rowData, index) => '<div class="mtc-card">...</div>'
         * @param {object} [options]      可选 { emptyHtml: '...' }
         */
        renderFromDone: function(tableSelector, res, cardBuilder, options){
            if(!this.isMobile()) return;
            options = options || {};
            var data = (res && res.data) || [];
            var $view = $(tableSelector).next('.layui-table-view');
            if(!$view.length) return;

            var $list = $view.find('.mtc-card-list');
            if(!$list.length){
                $list = $('<div class="mtc-card-list"></div>');
                $view.find('.layui-table-box').before($list);
                // 标记当前表格已启用卡片化，配合 CSS .layui-table-view.mtc-active
                // 只隐藏已启用页面的表体，不影响仅引入 CSS 未调用本函数的页面
                $view.addClass('mtc-active');
            }

            if(!data.length){
                $list.html(options.emptyHtml || '<div class="mtc-empty">暂无数据</div>');
                return;
            }

            var html = '';
            for(var i = 0; i < data.length; i++){
                try {
                    html += cardBuilder(data[i], i) || '';
                } catch(e){
                    console && console.error && console.error('[MobileTableCard] cardBuilder error:', e);
                }
            }
            $list.html(html);
        }
    };

    global.MobileTableCard = MTC;
})(window, window.jQuery || window.$);
