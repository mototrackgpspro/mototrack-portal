<div id="device_activity" style="width: 200px; height: 300px; margin: auto;"></div>

<script type='text/javascript'>
    $(document).ready(function () {
        $.plot('#device_activity',
            {!! json_encode($statuses) !!},
            {
                series: {
                    pie: {
                        innerRadius: 0.6,
                        radius: 0.95,
                        stroke: {
                            color: "#ffffff",
                            width: 3
                        },
                        label: {
                            show: false
                        },
                        show: true
                    }
                },
                grid: {
                    hoverable: true,
                    borderWidth: 0
                },
                tooltip: true,
                tooltipOpts: {
                    cssClass: "flotTip",
                    content: "%p.0%, %s",
                    shifts: { x: 20, y: 0 },
                    defaultTheme: false
                },
                legend: {
                    show: false,
                },
            });

        $('#device_activity').css('width', 'auto');
    });
</script>