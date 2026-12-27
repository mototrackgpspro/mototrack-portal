<style>
    /* device picture icons tinted with the status colour (moving / stopped / offline / engine idle) */
    .mt-tint-icon.ico-object-arrow{ display:inline-block; position:relative; line-height:0; isolation:isolate; font-size:0; }
    .mt-tint-icon.ico-object-arrow:before,
    .mt-tint-icon.ico-object-arrow:after{ content:none !important; display:none !important; }
    .mt-tint-icon > img{ display:block; }
    .mt-tint-icon > .mt-tint-layer{
        position:absolute; left:0; top:0; right:0; bottom:0; pointer-events:none;
        mix-blend-mode:color;
        -webkit-mask-size:contain; mask-size:contain;
        -webkit-mask-position:center; mask-position:center;
        -webkit-mask-repeat:no-repeat; mask-repeat:no-repeat;
    }
</style>
<script type="text/javascript">
    // Used by app.js for "Rotating icon" and "Icon" types: keeps the picture and colours it
    // with the device status colour, like the arrow icon.
    window.mtTintIcon = function (path, color) {
        var safePath = String(path || '').replace(/"/g, '%22').replace(/'/g, '%27').replace(/[()\s]/g, encodeURIComponent);
        var img = '<img src="' + safePath + '" />';

        // MotoTrack: pre-colored top-down map icons (moving/idle/online/offline) need no CSS color tint wash;
        // still wrap in .ico-object-arrow so Leaflet marker.rotate.js rotates them cleanly by heading.
        if (safePath.indexOf('/mt-straight-icons/') !== -1) {
            return '<i class="ico-object-arrow mt-tint-icon">' + img + '</i>';
        }

        if (!color || !/^[#a-zA-Z0-9(),.%\s]+$/.test(color))
            return img;

        var mask = "url('" + safePath + "')";

        // class ico-object-arrow: the map rotates this element (picture + colour together)
        return '<i class="ico-object-arrow mt-tint-icon">' + img +
            '<span class="mt-tint-layer" style="background:' + color + ';' +
            '-webkit-mask-image:' + mask + ';mask-image:' + mask + ';"></span></i>';
    };
</script>
