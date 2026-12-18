<script src="https://cdn.jsdelivr.net/npm/tinymce@7/tinymce.min.js"></script>
<script>
(function () {
    const uploadUrl = @json($uploadUrl);
    const csrf = @json(csrf_token());

    function stripOfficeCruft(html) {
        if (!html) return '';
        html = html.replace(/<!--\[if[\s\S]*?<!\[endif\]-->/gi, '');
        html = html.replace(/<!\[if[\s\S]*?<!\[endif\]>/gi, '');
        html = html.replace(/<!--[\s\S]*?-->/g, '');
        html = html.replace(/<\/?(?:o|w|v|m):[^>]*>/gi, '');
        html = html.replace(/<\/?xml[^>]*>/gi, '');
        html = html.replace(/\s(style|lang|dir|id|align|data-[^=]*)="[^"]*"/gi, '');
        html = html.replace(/\s(style|lang|dir|id|align|data-[^=]*)='[^']*'/gi, '');
        html = html.replace(/\sclass="(?![^"]*dc-)[^"]*"/gi, '');
        html = html.replace(/<\/?span(?:\s[^>]*)?>/gi, '');
        return html.trim();
    }

    window.dcCleanArticlePaste = function (editor) {
        const ed = editor || tinymce.activeEditor;
        if (!ed) return;
        ed.setContent(stripOfficeCruft(ed.getContent({ format: 'html' })));
    };

    tinymce.init({
        selector: @json($selector),
        menubar: false,
        plugins: 'link lists image',
        toolbar: 'undo redo | styles | bold italic underline | bullist numlist | link | image | alignleft aligncenter alignright',
        style_formats: [
            { title: 'Paragraph', format: 'p' },
            { title: 'Heading 2', format: 'h2' },
            { title: 'Heading 3', format: 'h3' },
        ],
        height: {{ (int) ($height ?? 320) }},
        branding: false,
        automatic_uploads: true,
        images_reuse_filename: false,
        images_upload_credentials: true,
        paste_data_images: false,
        relative_urls: false,
        remove_script_host: false,
        convert_urls: true,
        images_file_types: 'jpeg,jpg,png,gif,webp',
        image_class_list: [
            { title: 'Left', value: 'dc-img-left' },
            { title: 'Center', value: 'dc-img-center' },
            { title: 'Right', value: 'dc-img-right' },
        ],
        images_upload_handler: function (blobInfo) {
            return new Promise(function (resolve, reject) {
                if (blobInfo.blob().size > 5 * 1024 * 1024) {
                    reject('Image must be 5 MB or smaller.');
                    return;
                }
                const form = new FormData();
                form.append('file', blobInfo.blob(), blobInfo.filename());
                fetch(uploadUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: form,
                    credentials: 'same-origin',
                }).then(async (response) => {
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        const message = data.message || (data.errors && data.errors.file && data.errors.file[0]) || 'Upload failed.';
                        reject(message);
                        return;
                    }
                    if (!data.location) {
                        reject('Upload did not return an image URL.');
                        return;
                    }
                    resolve(data.location);
                }).catch(() => reject('Upload failed.'));
            });
        },
        file_picker_types: 'image',
        file_picker_callback: function (callback, value, meta) {
            if (meta.filetype !== 'image') return;
            const input = document.createElement('input');
            input.type = 'file';
            input.accept = 'image/*';
            input.onchange = function () {
                const file = input.files && input.files[0];
                if (!file) return;
                if (file.size > 5 * 1024 * 1024) {
                    alert('Image must be 5 MB or smaller.');
                    return;
                }
                const form = new FormData();
                form.append('file', file, file.name);
                fetch(uploadUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Accept': 'application/json',
                    },
                    body: form,
                    credentials: 'same-origin',
                }).then(async (response) => {
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok || !data.location) {
                        alert((data.message) || 'Upload failed.');
                        return;
                    }
                    callback(data.location, { alt: file.name, classes: 'dc-img-center' });
                }).catch(() => alert('Upload failed.'));
            };
            input.click();
        },
        paste_preprocess: function (editor, args) {
            args.content = stripOfficeCruft(args.content || '');
        },
        setup: function (editor) {
            const button = document.getElementById('dc-clean-paste');
            if (button) {
                button.addEventListener('click', function () {
                    window.dcCleanArticlePaste(editor);
                });
            }
        },
    });
})();
</script>
