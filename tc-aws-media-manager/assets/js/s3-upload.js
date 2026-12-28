document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.wp === 'undefined' || !window.wp.media) {
        return;
    }

    console.log('AWS Media Manager: Monitor de subida activo.');

    document.addEventListener('click', function (event) {
        const isDownloadableButton = event.target.closest('.downloadable_files .upload_file_button');

        if (!isDownloadableButton) {
            return;
        }

        console.log('AWS Media Manager: Modo privado activado para archivo descargable.');

        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('is_private_content', '1');
        window.history.replaceState({}, '', currentUrl.toString());

        const activeFrame = window.wp.media.frame;
        if (activeFrame) {
            activeFrame.on('close', function () {
                const cleanUrl = new URL(window.location.href);
                cleanUrl.searchParams.delete('is_private_content');
                window.history.replaceState({}, '', cleanUrl.toString());
            });
        }
    });

    if (window.wp.Uploader && window.wp.Uploader.queue) {
        window.wp.Uploader.queue.on('add', function () {
            setTimeout(function () {
                const cleanUrl = new URL(window.location.href);
                if (cleanUrl.searchParams.has('is_private_content')) {
                    cleanUrl.searchParams.delete('is_private_content');
                    window.history.replaceState({}, '', cleanUrl.toString());
                    console.log('AWS Media Manager: Modo público restablecido.');
                }
            }, 1000);
        });
    }
});
