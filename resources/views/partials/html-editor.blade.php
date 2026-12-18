@if ($enabled ?? true)
    <script src="https://cdn.jsdelivr.net/npm/tinymce@7/tinymce.min.js"></script>
    <script>
        tinymce.init({
            selector: @json($selector),
            menubar: false,
            plugins: 'link lists',
            toolbar: 'undo redo | bold italic underline | bullist numlist | link',
            height: {{ (int) ($height ?? 200) }},
            branding: false,
        });
    </script>
@endif
