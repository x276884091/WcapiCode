/**
 * editormd 媒体增强插件（PhpCode 适配版）
 * 功能：音频/视频/附件上传与 URL 插入
 * 依赖：jQuery、editormd、layui layer、EditorImagePlugin
 * 使用：在 editor_image_plugin.js 之后加载
 */
(function($) {
    'use strict';

    var EditorMediaPlugin = {
        defaults: {},

        mediaTypes: {
            audio: {
                label: '音频',
                icon: 'fa-music',
                accept: 'audio/*',
                exts: 'mp3,wav,ogg,m4a,aac,flac,wma',
                maxSize: 50 * 1024 * 1024,
                dir: 'videos',
            },
            video: {
                label: '视频',
                icon: 'fa-video-camera',
                accept: 'video/*',
                exts: 'mp4,webm,ogg,mov,avi,mkv,flv',
                maxSize: 200 * 1024 * 1024,
                dir: 'videos',
            },
            attachment: {
                label: '附件',
                icon: 'fa-paperclip',
                accept: '*',
                exts: 'pdf,doc,docx,xls,xlsx,ppt,pptx,zip,rar,7z,txt,csv,json,xml',
                maxSize: 100 * 1024 * 1024,
                dir: 'files',
            },
        },

        init: function(editor, options) {
            var config = $.extend({}, this.defaults, options);
            editor.mediaPluginConfig = config;
            var self = this;

            setTimeout(function() {
                self.addToolbarButtons(editor, config);
            }, 500);

            console.log('[EditorMediaPlugin] 初始化完成', editor.id);
        },

        addToolbarButtons: function(editor, config) {
            var self = this;
            var $container = $('#' + editor.id);
            var $imageBtn = $container.find('i.fa[name="image"]').parent('a');
            if ($imageBtn.length === 0) return;

            var buttonHtml = '';
            $.each(['audio', 'video', 'attachment'], function(i, type) {
                var cfg = self.mediaTypes[type];
                buttonHtml += '<a href="javascript:;" class="fa ' + cfg.icon + '" name="' + type + '-media" title="插入' + cfg.label + '" style="margin-left:2px;"></a>';
            });
            $imageBtn.after(buttonHtml);

            $.each(['audio', 'video', 'attachment'], function(i, type) {
                var $btn = $container.find('a[name="' + type + '-media"]');
                $btn.on('click', function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    self.showMediaDialog(editor, config, type);
                    return false;
                });
            });
        },

        showMediaDialog: function(editor, config, mediaType) {
            var self = this;
            var eid = editor.id;
            var typeCfg = this.mediaTypes[mediaType];
            var uploadUrl = GV.editormd_upload_url.replace(/dir=[^&]+/, 'dir=' + typeCfg.dir);

            var html = '<div style="padding:20px;">' +
                '<div class="layui-tab layui-tab-brief" lay-filter="mediaTab-' + eid + '-' + mediaType + '">' +
                '<ul class="layui-tab-title">' +
                '<li class="layui-this">' + typeCfg.label + ' URL</li>' +
                '<li>本地上传</li>' +
                '</ul>' +
                '<div class="layui-tab-content">' +
                '<div class="layui-tab-item layui-show">' +
                '<div class="layui-form-item"><label class="layui-form-label">' + typeCfg.label + '地址</label>' +
                '<div class="layui-input-block"><input type="text" id="media-url-' + eid + '-' + mediaType + '" placeholder="请输入' + typeCfg.label + ' URL" class="layui-input"></div></div>' +
                '</div>' +
                '<div class="layui-tab-item">' +
                '<div class="layui-form-item"><label class="layui-form-label">选择文件</label>' +
                '<div class="layui-input-block"><input type="file" id="media-file-' + eid + '-' + mediaType + '" accept="' + typeCfg.accept + '" class="layui-input"></div></div>' +
                '<div class="layui-form-mid" style="margin-left:110px;color:#999;font-size:12px;">支持 ' + typeCfg.exts + ' 格式，最大 ' + (typeCfg.maxSize / 1024 / 1024) + 'MB</div>' +
                '<div id="media-filename-' + eid + '-' + mediaType + '" style="display:none;margin:10px 0 0 110px;color:#666;font-size:13px;"></div>' +
                '</div>' +
                '</div></div></div>';

            layer.open({
                type: 1,
                title: '<i class="fa ' + typeCfg.icon + '"></i> 插入' + typeCfg.label,
                area: ['560px', '380px'],
                content: html,
                btn: ['插入', '取消'],
                yes: function(index, layero) {
                    var $layero = $(layero);
                    var activeTab = $layero.find('#media-url-' + eid + '-' + mediaType).closest('.layui-tab-item').index();

                    if (activeTab === 0) {
                        // URL 方式
                        var url = $layero.find('#media-url-' + eid + '-' + mediaType).val().trim();
                        if (!url) { layer.msg('请输入 URL'); return; }
                        self.insertMediaToEditor(editor, mediaType, url);
                        layer.close(index);
                    } else {
                        // 上传方式
                        var fileInput = $layero.find('#media-file-' + eid + '-' + mediaType)[0];
                        var file = fileInput.files[0];
                        if (!file) { layer.msg('请选择文件'); return; }
                        if (file.size > typeCfg.maxSize) {
                            layer.msg('文件大小超出限制（最大 ' + (typeCfg.maxSize / 1024 / 1024) + 'MB）');
                            return;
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
                            timeout: 600000,
                            success: function(res) {
                                layer.close(loadIdx);
                                if ((res.code == 0 || res.success == 1) && (res.path || res.url)) {
                                    var fileUrl = res.path || res.url;
                                    var originalName = res.title || file.name;
                                    self.insertMediaToEditor(editor, mediaType, fileUrl, originalName);
                                    layer.close(index);
                                } else {
                                    layer.msg(res.message || res.info || '上传失败');
                                }
                            },
                            error: function(xhr, status) {
                                layer.close(loadIdx);
                                var tip = status === 'timeout' ? '上传超时' : '网络错误，上传失败';
                                if (xhr.status === 413) tip = '文件过大，超出服务器限制';
                                layer.msg(tip);
                            }
                        });
                    }
                },
                btn2: function(index) { layer.close(index); },
                success: function(layero) {
                    $(layero).find('#media-file-' + eid + '-' + mediaType).on('change', function() {
                        var file = this.files[0];
                        if (file) {
                            $(layero).find('#media-filename-' + eid + '-' + mediaType)
                                .text(file.name + ' (' + (file.size / 1024 / 1024).toFixed(2) + ' MB)')
                                .show();
                        }
                    });
                }
            });
        },

        insertMediaToEditor: function(editor, mediaType, url, originalName) {
            var html = '';

            if (mediaType === 'audio') {
                html = '\n\n<audio controls>\n  <source src="' + url + '">\n  您的浏览器不支持 audio 元素。\n</audio>\n\n';
            } else if (mediaType === 'video') {
                html = '\n\n<video controls>\n  <source src="' + url + '">\n  您的浏览器不支持 video 元素。\n</video>\n\n';
            } else if (mediaType === 'attachment') {
                var name = originalName || url.split('/').pop() || '下载文件';
                html = '\n\n<a id="download" href="' + url + '" download="' + name + '">' + name + '</a>\n\n';
            }

            editor.insertValue(html);
            editor.focus();
        }
    };

    window.EditorMediaPlugin = EditorMediaPlugin;

    // 全局自动初始化
    $(function() {
        setTimeout(function() {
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

                if (editor && !editor.mediaPluginConfig) {
                    EditorMediaPlugin.init(editor, {});
                }
            });
        }, 1500);
    });

})(jQuery);
