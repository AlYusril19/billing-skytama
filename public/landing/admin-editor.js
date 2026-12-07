/*
 * Editor teks kaya untuk konten landing page (dashboard admin).
 * TinyMCE 7 community, self-hosted di /vendor/tinymce (lisensi GPL-2.0-or-later, license_key "gpl").
 *
 * Pemakaian: <textarea data-rich-editor data-upload-url="..." data-height="420">.
 * HTML hasil editor tetap disanitasi ulang di server (Landing\Support\RichText).
 */
(function () {
    'use strict';

    if (!window.tinymce) {
        return;
    }

    var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

    function uploadHandler(url) {
        return function (blobInfo, progress) {
            var form = new FormData();
            form.append('file', blobInfo.blob(), blobInfo.filename());

            return fetch(url, {
                method: 'POST',
                body: form,
                credentials: 'same-origin',
                headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (res) {
                return res.json().catch(function () { return {}; }).then(function (json) {
                    if (!res.ok || !json.location) {
                        var msg = (json.errors && json.errors.file && json.errors.file[0]) || json.message || 'Gagal mengunggah gambar.';
                        throw { message: msg, remove: true };
                    }
                    return json.location;
                });
            });
        };
    }

    document.querySelectorAll('textarea[data-rich-editor]').forEach(function (el) {
        var uploadUrl = el.getAttribute('data-upload-url');
        var invalid = el.classList.contains('is-invalid');

        tinymce.init({
            target: el,
            license_key: 'gpl',
            promotion: false,
            branding: false,
            menubar: false,
            height: parseInt(el.getAttribute('data-height') || '380', 10),
            min_height: 260,
            plugins: 'advlist autolink lists link image table code wordcount autoresize fullscreen',
            toolbar: 'blocks | bold italic underline strikethrough | bullist numlist blockquote | alignleft aligncenter alignright | link image table hr | removeformat code fullscreen',
            toolbar_mode: 'sliding',
            block_formats: 'Paragraf=p; Judul 2=h2; Judul 3=h3; Judul 4=h4',
            autoresize_bottom_margin: 20,
            max_height: 720,
            // Selaras dengan whitelist server (RichText::ALLOWED); sisanya dibuang di server juga.
            valid_elements: 'p[style],br,h2[style],h3[style],h4[style],strong/b,em/i,u,s,sub,sup,blockquote,ul,ol[start],li,hr,'
                + 'a[href|title|target|rel],img[src|alt|width|height|title],table[style],thead,tbody,tr,th[colspan|rowspan|style],'
                + 'td[colspan|rowspan|style],caption,span[style]',
            valid_styles: { '*': 'text-align,width,height' },
            invalid_elements: 'script,style,iframe,object,embed,form,input,button',
            link_default_target: '_blank',
            link_assume_external_targets: 'https',
            link_title: false,
            target_list: [{ title: 'Tab yang sama', value: '' }, { title: 'Tab baru', value: '_blank' }],
            image_caption: false,
            image_dimensions: false,
            image_description: true,
            relative_urls: false,
            remove_script_host: true,
            automatic_uploads: true,
            images_reuse_filename: false,
            images_file_types: 'jpg,jpeg,png,webp',
            images_upload_handler: uploadUrl ? uploadHandler(uploadUrl) : undefined,
            paste_data_images: !!uploadUrl,
            file_picker_types: uploadUrl ? 'image' : '',
            content_style: 'body{font-family:"Public Sans",system-ui,sans-serif;font-size:15px;line-height:1.65;color:#384551;margin:14px}'
                + 'img{max-width:100%;height:auto;border-radius:8px}blockquote{border-left:4px solid #696cff;margin:0;padding:4px 16px;color:#566a7f}'
                + 'table{border-collapse:collapse;width:100%}td,th{border:1px solid #d9dee3;padding:6px 10px}',
            setup: function (editor) {
                editor.on('init', function () {
                    if (invalid) {
                        editor.getContainer().style.borderColor = '#ff3e1d';
                    }
                });
                editor.on('change input undo redo', function () { editor.save(); });
            }
        });
    });

    // Pastikan isi editor tersalin ke textarea sebelum form dikirim.
    document.addEventListener('submit', function () { if (window.tinymce) { tinymce.triggerSave(); } }, true);
})();
