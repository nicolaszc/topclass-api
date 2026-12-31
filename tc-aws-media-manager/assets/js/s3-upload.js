document.addEventListener('DOMContentLoaded', function () {
    if (typeof window.wp === 'undefined' || !window.wp.media) {
        return;
    }

    function isPrivateRadioSelected() {
        const checked = document.querySelector('input[name="mp_s3_upload_mode"]:checked');
        return Boolean(checked && checked.value === 'private');
    }

    function setPrivateParam(enabled) {
        const currentUrl = new URL(window.location.href);
        if (enabled) {
            currentUrl.searchParams.set('is_private_content', '1');
        } else {
            currentUrl.searchParams.delete('is_private_content');
        }
        window.history.replaceState({}, '', currentUrl.toString());
    }

    document.addEventListener('click', function (event) {
        const isDownloadableButton = event.target.closest('.downloadable_files .upload_file_button');

        if (!isDownloadableButton) {
            return;
        }

        const checkedRadio = document.querySelector('input[name="mp_s3_upload_mode"]:checked');
        const wantPrivate = checkedRadio ? checkedRadio.value === 'private' : true;
        setPrivateParam(wantPrivate);

        const activeFrame = window.wp.media.frame;
        if (activeFrame) {
            activeFrame.on('close', function () {
                if (!isPrivateRadioSelected()) {
                    setPrivateParam(false);
                }
            });
        }
    });

    if (window.wp.Uploader && window.wp.Uploader.queue) {
        window.wp.Uploader.queue.on('add', function () {
            setTimeout(function () {
                if (!isPrivateRadioSelected()) {
                    const cleanUrl = new URL(window.location.href);
                    if (cleanUrl.searchParams.has('is_private_content')) {
                        setPrivateParam(false);
                    }
                }
            }, 1000);
        });
    }
});
