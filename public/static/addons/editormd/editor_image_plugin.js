/**
 * editormd 图片增强插件（PhpCode 适配版）
 * 功能：自定义图片弹窗（URL输入 + 本地上传）+ 粘贴图片自动上传
 * 依赖：jQuery、editormd、layui layer
 * 使用：在 editormd.html 中自动加载
 */
(function($) {
    'use strict';

    var EditorImagePlugin = {
        defaults: {
            uploadUrl: '',
            maxFileSize: 10 * 1024 * 1024,
            allowedExts: ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'],
            defaultSize: 'max-width: 80%; height: auto;',
        },

        init: function(editor, options) {
            var config = $.extend({}, this.defaults, options);
            editor.imagePluginConfig = config;
            var self = this;

            setTimeout(function() {
                self.bindImageButton(editor, config);
                self.bindPasteEvent(editor, config);
            }, 300);

            console.log('[EditorImagePlugin] 初始化完成', editor.id);
        },

        bindImageButton: function(editor, config) {
            var self = this;
            var $container = $('#' + editor.id);
            var $imageBtn = $container.find('i.fa[name="image"]').parent('a');
            if ($imageBtn.length === 0) return;

            $imageBtn.unbind('click').on('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                self.showImageDialog(editor, config);
                return false;
            });
        },

        showImageDialog: function(editor, config) {
            var self = this;
            var eid = editor.id;
            var uploadUrl = config.uploadUrl || GV.editormd_upload_url;

            var html = '<div style="padding:20px;">' +
                '<div class="layui-tab layui-tab-brief" lay-filter="imgTab-' + eid + '">' +
                '<ul class="layui-tab-title">' +
                '<li class="layui-this">图片 URL</li>' +
                '<li>本地上传</li>' +
                '</ul>' +
                '<div class="layui-tab-content">' +
                '<div class="layui-tab-item layui-show">' +
                '<div class="layui-form-item"><label class="layui-form-label">图片地址</label>' +
                '<div class="layui-input-block"><input type="text" id="img-url-' + eid + '" placeholder="http:// 或 https:// 开头" class="layui-input"></div></div>' +
                '</div>' +
                '<div class="layui-tab-item">' +
                '<div class="layui-form-item"><label class="layui-form-label">选择图片</label>' +
                '<div class="layui-input-block"><input type="file" id="img-file-' + eid + '" accept="image/*" class="layui-input"></div></div>' +
                '<div id="img-preview-' + eid + '" style="display:none;margin:10px 0 0 110px;">' +
                '<img style="max-width:200px;max-height:150px;border:1px solid #eee;border-radius:4px;"></div>' +
                '</div>' +
                '</div></div></div>';

            var layerIdx = layer.open({
                type: 1,
                title: '<i class="fa fa-photo"></i> 插入图片',
                area: ['560px', '400px'],
                content: html,
                btn: ['插入图片', '取消'],
                yes: function(index) {
                    var activeTab = $('#img-url-' + eid).closest('.layui-tab-item').index();
                    if (activeTab === 0) {
                        // URL 方式
                        var url = $('#img-url-' + eid).val().trim();
                        if (!url) { layer.msg('请输入图片 URL'); return; }
                        var size = config.defaultSize;
                        self.insertImageToEditor(editor, url, size);
                        layer.close(index);
                    } else {
                        // 上传方式
                        var fileInput = document.getElementById('img-file-' + eid);
                        var file = fileInput.files[0];
                        if (!file) { layer.msg('请选择图片文件'); return; }

                        var ext = file.name.split('.').pop().toLowerCase();
                        if (config.allowedExts.indexOf(ext) === -1) {
                            layer.msg('不支持的图片格式: ' + ext); return;
                        }
                        if (file.size > config.maxFileSize) {
                            layer.msg('图片大小超出限制（最大 10MB）'); return;
                        }

                        var formData = new FormData();
                        formData.append('editormd-image-file', file);
                        var loadIdx = layer.load(2, {shade: [0.3, '#000']});

                        $.ajax({
                            url: uploadUrl,
                            type: 'POST',
                            data: formData,
                            processData: false,
                            contentType: false,
                            dataType: 'json',
                            success: function(res) {
                                layer.close(loadIdx);
                                if ((res.code == 0 || res.success == 1) && (res.path || res.url)) {
                                    var imgUrl = res.path || res.url;
                                    self.insertImageToEditor(editor, imgUrl, config.defaultSize);
                                    layer.close(index);
                                } else {
                                    layer.msg(res.message || res.info || '图片上传失败');
                                }
                            },
                            error: function() {
                                layer.close(loadIdx);
                                layer.msg('网络错误，上传失败');
                            }
                        });
                    }
                },
                btn2: function(index) { layer.close(index); },
                success: function(layero) {
                    // 文件选择预览
                    $(layero).find('#img-file-' + eid).on('change', function() {
                        var file = this.files[0];
                        if (file) {
                            var reader = new FileReader();
                            reader.onload = function(e) {
                                $(layero).find('#img-preview-' + eid + ' img').attr('src', e.target.result);
                                $(layero).find('#img-preview-' + eid).show();
                            };
                            reader.readAsDataURL(file);
                        }
                    });
                    // 回车提交
                    $(layero).find('#img-url-' + eid).on('keydown', function(e) {
                        if (e.key === 'Enter') $(layero).find('.layui-layer-btn0').click();
                    });
                }
            });
        },

        insertImageToEditor: function(editor, url, size) {
            var selection = editor.getSelection();
            var alt = selection || 'image';
            var md;
            if (size) {
                md = '\n\n<img src="' + url + '" alt="' + alt + '" style="' + size + '" />\n\n';
            } else {
                md = '\n\n![' + alt + '](' + url + ')\n\n';
            }
            editor.insertValue(md);
            editor.focus();
        },

        bindPasteEvent: function(editor, config) {
            var self = this;
            var cm = editor.codeMirror;
            if (!cm) return;
            if (cm instanceof jQuery || (cm.length !== undefined && cm[0])) {
                cm = cm[0].CodeMirror;
            }
            if (!cm || !cm.getInputField) return;
            var inputField = cm.getInputField();
            if (!inputField) return;

            $(inputField).on('paste', function(e) {
                var originalEvent = e.originalEvent || e;
                var clipboardData = originalEvent.clipboardData || window.clipboardData;
                if (!clipboardData || !clipboardData.items) return;

                for (var i = 0; i < clipboardData.items.length; i++) {
                    var item = clipboardData.items[i];
                    if (item.kind === 'file' && item.type.indexOf('image/') !== -1) {
                        e.preventDefault();
                        e.stopPropagation();
                        var file = item.getAsFile();
                        self.handlePasteImage(editor, config, file);
                        return;
                    }
                }
            });
        },

        handlePasteImage: function(editor, config, file) {
            var ext = file.type.split('/')[1] || 'png';
            var fileName = 'paste_' + Date.now() + '.' + ext;
            var newFile = new File([file], fileName, { type: file.type });
            var uploadUrl = config.uploadUrl || GV.editormd_upload_url;

            // 插入占位符
            var placeholder = '![' + fileName + ' uploading...]()';
            editor.insertValue(placeholder);

            var formData = new FormData();
            formData.append('editormd-image-file', newFile);

            $.ajax({
                url: uploadUrl,
                type: 'POST',
                data: formData,
                processData: false,
                contentType: false,
                dataType: 'json',
                success: function(res) {
                    if ((res.code == 0 || res.success == 1) && (res.path || res.url)) {
                        var imgUrl = res.path || res.url;
                        var val = editor.getValue();
                        editor.setValue(val.replace(placeholder, '![](' + imgUrl + ')'));
                    } else {
                        var val = editor.getValue();
                        editor.setValue(val.replace(placeholder, ''));
                        layer.msg(res.message || '图片上传失败');
                    }
                },
                error: function() {
                    var val = editor.getValue();
                    editor.setValue(val.replace(placeholder, ''));
                    layer.msg('图片上传请求失败');
                }
            });
        }
    };

    window.EditorImagePlugin = EditorImagePlugin;

    // 全局自动初始化
    $(function() {
        setTimeout(function() {
            // 查找所有 editormd 容器（.js-editormd 是 editormd.html 模板中的选择器）
            var $containers = $('.js-editormd, .editormd');
            $containers.each(function() {
                var $container = $(this);
                var containerId = $container.attr('id');
                if (!containerId) return;

                // 优先通过 editormd 内部实例注册表获取
                var editor = null;
                if (typeof editormd !== 'undefined' && editormd.editormds) {
                    editor = editormd.editormds[containerId];
                }
                // 回退：从 window 全局变量查找
                if (!editor) {
                    var possibleVarNames = [
                        containerId.replace(/-/g, '_') + 'Editor',
                        containerId.replace(/-/g, '_'),
                        'editor_' + containerId,
                        containerId + 'Editor'
                    ];
                    for (var i = 0; i < possibleVarNames.length; i++) {
                        if (window[possibleVarNames[i]] && window[possibleVarNames[i]].codeMirror) {
                            editor = window[possibleVarNames[i]];
                            break;
                        }
                    }
                }
                if (!editor) {
                    for (var key in window) {
                        if (window.hasOwnProperty(key) && window[key] &&
                            typeof window[key] === 'object' &&
                            window[key].codeMirror &&
                            (window[key].id === containerId ||
                             (window[key].settings && window[key].settings.id === containerId))) {
                            editor = window[key];
                            break;
                        }
                    }
                }

                if (editor && !editor.imagePluginConfig) {
                    EditorImagePlugin.init(editor, {
                        uploadUrl: GV.editormd_upload_url || ''
                    });
                }
            });
        }, 1000);
    });

})(jQuery);
