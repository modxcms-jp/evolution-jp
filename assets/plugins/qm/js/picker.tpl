<script type="text/javascript" charset="UTF-8">
    function SetUrl(url, width, height, alt) {
        const field = document.getElementById('tv[+tv_name+]');
        if (!field) {
            return;
        }
        // 別のホストを設定したファイルピッカーは、ホストつきの URL を返す
        field.value = /^([a-z]+:)?\/\//i.test(url) ? url : "[+site_url+]" + url;
        field.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function OpenServerBrowser(url, width, height) {
        let iLeft = (screen.width - width) / 2;
        let iTop = (screen.height - height) / 2;

        let sOptions = "toolbar=no,status=no,resizable=yes,dependent=yes";
        sOptions += ",width=" + width;
        sOptions += ",height=" + height;
        sOptions += ",left=" + iLeft;
        sOptions += ",top=" + iTop;

        let oWindow = window.open(url, "FCKBrowseWindow", sOptions);
    }

    function openPicker(type) {
        let w = screen.width * 0.7;
        let h = screen.height * 0.7;
        OpenServerBrowser("[+manager_path+]media/browser/evo/browser.php?type=" + type, w, h);
    }

    function BrowseServer() {
        openPicker("images");
    }

    function BrowseFileServer() {
        openPicker("files");
    }

    (function () {
        const field = document.getElementById('tv[+tv_name+]');
        const preview = document.getElementById('qm-tv-image-preview');
        if (!field || !preview) {
            return;
        }
        // 選んだ画像でプレビューを差し替える（値は属性に入るので、文字列をつながずに img.src へ入れる）
        field.addEventListener('change', function () {
            preview.replaceChildren();
            if (field.value === '') {
                return;
            }
            const img = document.createElement('img');
            img.id = 'img_preview';
            img.className = 'qm-tv-image-preview-drskip qm-tv-image-preview-skip';
            img.alt = '';
            img.src = field.value;
            preview.append(img);
        });
    })();
</script>
