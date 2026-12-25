/**
 * AjCaptcha - 滑动拼图验证码前端组件（弹层模式）
 * 默认仅显示触发按钮，点击后弹出滑块界面，验证通过自动关闭
 */
;(function(global) {
    'use strict';

    var AjCaptcha = {
        defaults: {
            el: '#ajcaptcha-container',
            getUrl: '/addons/ajcaptcha/get',
            checkUrl: '/addons/ajcaptcha/check',
            inputName: 'verify',
            triggerText: '点击进行人机验证',
            successText: '✓ 验证通过',
            onSuccess: null,
            onFail: null,
            onRefresh: null,
            onClose: null,
            writeInput: true
        },

        init: function(options) {
            var self = this;
            self.options = self._extend({}, self.defaults, options);
            self.el = document.querySelector(self.options.el);
            if (!self.el) return;

            self.verified = false;
            self.token = '';
            self.modalOpened = false;
            self._renderTrigger();
        },

        // 独立弹层：不占用页面表单滑块的单例状态，不写隐藏域
        open: function(options) {
            var instance = Object.create(this);
            instance.options = this._extend({}, this.defaults, options);
            instance.options.writeInput = false;
            instance.el = null;
            instance.trigger = null;
            instance.verified = false;
            instance.token = '';
            instance.modalOpened = false;
            instance._openModal();
            return instance;
        },

        // 渲染触发按钮
        _renderTrigger: function() {
            var self = this;
            if (!self.el) return;
            self.el.innerHTML =
                '<div class="ajcaptcha-trigger" tabindex="0">' +
                    '<span class="ajcaptcha-trigger-icon">&#9745;</span>' +
                    '<span class="ajcaptcha-trigger-text">' + self.options.triggerText + '</span>' +
                '</div>';
            self.trigger = self.el.querySelector('.ajcaptcha-trigger');
            self.trigger.addEventListener('click', function() {
                if (self.verified) return;
                self._openModal();
            });
        },

        // 打开弹层
        _openModal: function() {
            var self = this;
            if (self.modalOpened) return;
            self.modalOpened = true;

            // 创建遮罩与弹层
            var mask = document.createElement('div');
            mask.className = 'ajcaptcha-mask';
            mask.innerHTML =
                '<div class="ajcaptcha-modal" role="dialog">' +
                    '<div class="ajcaptcha-modal-header">' +
                        '<span class="ajcaptcha-modal-title">请完成安全验证</span>' +
                        '<span class="ajcaptcha-modal-close" title="关闭">&times;</span>' +
                    '</div>' +
                    '<div class="ajcaptcha-modal-body">' +
                        '<div class="ajcaptcha-wrap">' +
                            '<div class="ajcaptcha-img-box">' +
                                '<div class="ajcaptcha-bg"><img class="ajcaptcha-bg-img" src="" alt=""></div>' +
                                '<div class="ajcaptcha-slider-piece"><img class="ajcaptcha-piece-img" src="" alt=""></div>' +
                                '<div class="ajcaptcha-loading"><span>加载中...</span></div>' +
                                '<div class="ajcaptcha-refresh" title="刷新"><i>&#x21bb;</i></div>' +
                                '<div class="ajcaptcha-result"></div>' +
                            '</div>' +
                            '<div class="ajcaptcha-slider-bar">' +
                                '<div class="ajcaptcha-slider-track">' +
                                    '<span class="ajcaptcha-slider-tip">向右拖动滑块完成拼图</span>' +
                                    '<div class="ajcaptcha-slider-fill"></div>' +
                                '</div>' +
                                '<div class="ajcaptcha-slider-btn">&rarr;</div>' +
                            '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>';
            document.body.appendChild(mask);
            self.mask = mask;
            self.modal = mask.querySelector('.ajcaptcha-modal');

            // 缓存DOM
            self.dom = {
                wrap: self.modal.querySelector('.ajcaptcha-wrap'),
                bgImg: self.modal.querySelector('.ajcaptcha-bg-img'),
                pieceImg: self.modal.querySelector('.ajcaptcha-piece-img'),
                piece: self.modal.querySelector('.ajcaptcha-slider-piece'),
                loading: self.modal.querySelector('.ajcaptcha-loading'),
                refresh: self.modal.querySelector('.ajcaptcha-refresh'),
                result: self.modal.querySelector('.ajcaptcha-result'),
                bar: self.modal.querySelector('.ajcaptcha-slider-bar'),
                track: self.modal.querySelector('.ajcaptcha-slider-track'),
                fill: self.modal.querySelector('.ajcaptcha-slider-fill'),
                btn: self.modal.querySelector('.ajcaptcha-slider-btn'),
                tip: self.modal.querySelector('.ajcaptcha-slider-tip')
            };

            // 关闭事件
            var closeBtn = mask.querySelector('.ajcaptcha-modal-close');
            closeBtn.addEventListener('click', function() { self._closeModal(); });
            mask.addEventListener('click', function(e) {
                if (e.target === mask) self._closeModal();
            });
            self._escHandler = function(e) {
                if (e.keyCode === 27) self._closeModal();
            };
            document.addEventListener('keydown', self._escHandler);

            self._bindEvents();
            self._loadCaptcha();

            // 入场动画
            setTimeout(function() {
                mask.classList.add('ajcaptcha-mask-show');
            }, 10);
        },

        // 关闭弹层
        _closeModal: function() {
            var self = this;
            if (!self.modalOpened) return;
            self.modalOpened = false;
            if (self._escHandler) {
                document.removeEventListener('keydown', self._escHandler);
                self._escHandler = null;
            }
            if (self._cleanup) {
                self._cleanup();
                self._cleanup = null;
            }
            if (self.mask) {
                self.mask.classList.remove('ajcaptcha-mask-show');
                var m = self.mask;
                self.mask = null;
                self.modal = null;
                setTimeout(function() {
                    if (m && m.parentNode) m.parentNode.removeChild(m);
                }, 200);
            }
            if (self.options && typeof self.options.onClose === 'function') {
                var onClose = self.options.onClose;
                self.options.onClose = null;
                onClose();
            }
        },

        _bindEvents: function() {
            var self = this;

            // 刷新按钮
            self.dom.refresh.addEventListener('click', function() {
                self._loadCaptcha();
            });

            // 滑块拖动
            var startX = 0, moving = false;
            var barWidth = 0, btnWidth = 0, maxMove = 0;

            var onStart = function(e) {
                if (self.verified) return;
                e.preventDefault();
                moving = true;
                startX = self._getClientX(e);
                barWidth = self.dom.track.offsetWidth;
                btnWidth = self.dom.btn.offsetWidth;
                maxMove = barWidth - btnWidth;
                self.dom.btn.classList.add('ajcaptcha-slider-btn-active');
                self.dom.tip.style.opacity = '0';
            };

            var onMove = function(e) {
                if (!moving) return;
                e.preventDefault();
                var x = self._getClientX(e) - startX;
                if (x < 0) x = 0;
                if (x > maxMove) x = maxMove;

                self.dom.btn.style.left = x + 'px';
                self.dom.fill.style.width = (x + btnWidth / 2) + 'px';

                var imgWidth = self.dom.bgImg.offsetWidth || 310;
                var pieceWidth = self.dom.pieceImg.offsetWidth || 55;
                var pieceX = (x / maxMove) * (imgWidth - pieceWidth);
                self.dom.piece.style.left = pieceX + 'px';
            };

            var onEnd = function(e) {
                if (!moving) return;
                moving = false;
                self.dom.btn.classList.remove('ajcaptcha-slider-btn-active');

                var x = parseInt(self.dom.btn.style.left) || 0;
                var imgWidth = self.dom.bgImg.offsetWidth || 310;
                var pieceWidth = self.dom.pieceImg.offsetWidth || 55;
                var pieceX = (x / maxMove) * (imgWidth - pieceWidth);

                self._verify(pieceX);
            };

            self.dom.btn.addEventListener('mousedown', onStart);
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onEnd);

            self.dom.btn.addEventListener('touchstart', onStart);
            document.addEventListener('touchmove', onMove, {passive: false});
            document.addEventListener('touchend', onEnd);

            self._cleanup = function() {
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup', onEnd);
                document.removeEventListener('touchmove', onMove);
                document.removeEventListener('touchend', onEnd);
            };
        },

        _loadCaptcha: function() {
            var self = this;
            if (!self.dom) return;
            self._reset();
            self.dom.loading.style.display = 'flex';
            self.dom.result.style.display = 'none';
            self.dom.result.className = 'ajcaptcha-result';

            self._ajax('GET', self.options.getUrl, null, function(res) {
                if (!self.dom) return;
                self.dom.loading.style.display = 'none';
                if (res.code === 1 && res.data) {
                    self.token = res.data.token;
                    self.dom.bgImg.src = res.data.bg_base64;
                    self.dom.pieceImg.src = res.data.slider_base64;
                    self.dom.piece.style.top = res.data.y + 'px';
                    self.dom.piece.style.left = '0px';
                    self.dom.piece.style.display = 'block';
                    if (self.options.onRefresh) self.options.onRefresh();
                } else {
                    self._showLoadFail();
                }
            }, function() {
                self._showLoadFail();
            });
        },

        _showLoadFail: function() {
            var self = this;
            if (!self.dom) return;
            self.dom.loading.innerHTML = '<span>加载失败，点击刷新</span>';
            self.dom.loading.style.display = 'flex';
            self.dom.loading.style.cursor = 'pointer';
            self.dom.loading.onclick = function() {
                self.dom.loading.style.cursor = '';
                self.dom.loading.onclick = null;
                self.dom.loading.innerHTML = '<span>加载中...</span>';
                self._loadCaptcha();
            };
        },

        _verify: function(x) {
            var self = this;
            var postData = 'token=' + encodeURIComponent(self.token) + '&x=' + Math.round(x);

            self._ajax('POST', self.options.checkUrl, postData, function(res) {
                if (res.code === 1 && res.data && res.data.verify_token) {
                    self.verified = true;
                    self._showResult(true, '验证通过');
                    self.dom.btn.classList.add('ajcaptcha-slider-btn-success');
                    self.dom.fill.classList.add('ajcaptcha-slider-fill-success');

                    // 写入触发按钮成功状态
                    self._setTriggerSuccess(res.data.verify_token);
                    // 写入 hidden input
                    self._setVerifyInput(res.data.verify_token);

                    if (self.options.onSuccess) self.options.onSuccess(res.data.verify_token);

                    // 延迟自动关闭弹层
                    setTimeout(function() {
                        self._closeModal();
                    }, 700);
                } else {
                    self._showResult(false, (res && res.msg) || '验证失败');
                    self.dom.wrap.classList.add('ajcaptcha-shake');
                    setTimeout(function() {
                        if (!self.dom) return;
                        self.dom.wrap.classList.remove('ajcaptcha-shake');
                        self._loadCaptcha();
                    }, 800);
                    if (self.options.onFail) self.options.onFail();
                }
            }, function() {
                self._showResult(false, '网络错误');
                setTimeout(function() {
                    if (!self.dom) return;
                    self._loadCaptcha();
                }, 1000);
            });
        },

        _setTriggerSuccess: function(token) {
            var self = this;
            if (!self.trigger) return;
            self.trigger.classList.add('ajcaptcha-trigger-success');
            self.trigger.innerHTML =
                '<span class="ajcaptcha-trigger-icon">&#10003;</span>' +
                '<span class="ajcaptcha-trigger-text">' + self.options.successText + '</span>';
        },

        // 外部调用：重置触发按钮（验证失败/表单错误时）
        reset: function() {
            var self = this;
            self.verified = false;
            self.token = '';
            self._setVerifyInput('');
            self._renderTrigger();
        },

        _showResult: function(success, msg) {
            var self = this;
            if (!self.dom) return;
            self.dom.result.style.display = 'block';
            self.dom.result.className = 'ajcaptcha-result ' + (success ? 'ajcaptcha-result-success' : 'ajcaptcha-result-fail');
            self.dom.result.textContent = msg;
            if (success) {
                setTimeout(function() {
                    if (self.dom && self.dom.result) self.dom.result.style.display = 'none';
                }, 1500);
            }
        },

        _reset: function() {
            var self = this;
            if (!self.dom) return;
            self.dom.btn.style.left = '0px';
            self.dom.fill.style.width = '0px';
            self.dom.piece.style.left = '0px';
            self.dom.piece.style.display = 'none';
            self.dom.btn.classList.remove('ajcaptcha-slider-btn-success');
            self.dom.fill.classList.remove('ajcaptcha-slider-fill-success');
            self.dom.tip.style.opacity = '1';
        },

        _setVerifyInput: function(token) {
            var self = this;
            if (self.options && self.options.writeInput === false) return;
            // 优先找同级 hidden input
            var box = self._closestVerifyBox(self.el);
            var input = null;
            if (box) input = box.querySelector('input[name="' + self.options.inputName + '"]');
            if (!input) {
                var form = self._closestForm(self.el);
                if (form) input = form.querySelector('input[name="' + self.options.inputName + '"]');
                if (form && !input) {
                    input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = self.options.inputName;
                    form.appendChild(input);
                }
            }
            if (input) input.value = token;
        },

        _closestVerifyBox: function(el) {
            while (el) {
                if (el.classList && el.classList.contains('verify-box')) return el;
                el = el.parentElement;
            }
            return null;
        },

        _closestForm: function(el) {
            while (el) {
                if (el.tagName === 'FORM') return el;
                el = el.parentElement;
            }
            return document.querySelector('form') || document.querySelector('.layui-form');
        },

        _getClientX: function(e) {
            if (e.touches && e.touches.length > 0) return e.touches[0].clientX;
            if (e.changedTouches && e.changedTouches.length > 0) return e.changedTouches[0].clientX;
            return e.clientX;
        },

        _ajax: function(method, url, data, success, error) {
            if (typeof jQuery !== 'undefined') {
                jQuery.ajax({
                    url: url,
                    type: method,
                    data: method === 'POST' ? data : null,
                    dataType: 'json',
                    contentType: method === 'POST' ? 'application/x-www-form-urlencoded' : undefined,
                    success: function(res) { success(res); },
                    error: function() { if (error) error(); }
                });
                return;
            }

            var xhr = new XMLHttpRequest();
            xhr.open(method, url, true);
            if (method === 'POST') {
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            }
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    if (xhr.status === 200) {
                        try {
                            var res = JSON.parse(xhr.responseText);
                            success(res);
                        } catch(e) {
                            if (error) error();
                        }
                    } else {
                        if (error) error();
                    }
                }
            };
            xhr.send(data);
        },

        _extend: function(target) {
            for (var i = 1; i < arguments.length; i++) {
                var source = arguments[i];
                if (source) {
                    for (var key in source) {
                        if (source.hasOwnProperty(key)) {
                            target[key] = source[key];
                        }
                    }
                }
            }
            return target;
        },

        destroy: function() {
            this._closeModal();
            if (this.el) this.el.innerHTML = '';
        }
    };

    global.AjCaptcha = AjCaptcha;

})(typeof window !== 'undefined' ? window : this);
