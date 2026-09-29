<?php

namespace Cmsv6;

/**
 * Builds live-video URLs from the templates in config/cmsv6.php.
 * The jsession is fetched server-side; the CMSV6 password never reaches the browser/app.
 */
class VideoUrls
{
    /** @var Cmsv6Client */
    protected $client;

    protected $config;

    public function __construct(Cmsv6Client $client, array $config)
    {
        $this->client = $client;
        $this->config = $config;
    }

    /**
     * @param array $device   output of DeviceDirectory::present()
     * @param int   $channel  0-based channel, or -1 for "all" (player only)
     * @param int   $stream   0 = main, 1 = sub
     */
    public function live(array $device, int $channel = 0, ?int $stream = null): array
    {
        $stream = $stream ?? (int) $this->config['video']['default_stream'];
        $jsession = $this->client->jsession();

        $vars = [
            'public_url' => $this->config['public_url'],
            'media_host' => $this->config['video']['media_host'],
            'media_port' => $this->config['video']['media_port'],
            'media_http' => $this->config['video']['media_http'],
            'jsession'   => $jsession,
            'devIdno'    => rawurlencode($device['devIdno']),
            'channel'    => max(0, $channel),
            'channels'   => $device['channels'],
            'stream'     => $stream,
        ];

        $urls = [];
        foreach ($this->config['video']['templates'] as $key => $template) {
            $urls[$key] = $this->fill($template, $vars);
        }

        // One stream URL per channel (handy for multi-camera grids in the app)
        $perChannel = [];
        for ($ch = 0; $ch < $device['channels']; $ch++) {
            $v = array_merge($vars, ['channel' => $ch]);
            $perChannel[] = [
                'channel' => $ch,
                'name'    => $device['channel_names'][$ch] ?? ('CH' . ($ch + 1)),
                'rtsp'    => $this->fill($this->config['video']['templates']['rtsp'], $v),
                'rtmp'    => $this->fill($this->config['video']['templates']['rtmp'], $v),
                'flv'     => $this->fill($this->config['video']['templates']['flv'], $v),
                'hls'     => $this->fill($this->config['video']['templates']['hls'], $v),
            ];
        }

        return [
            'mode'     => $this->config['video']['mode'],
            'device'   => $device,
            'stream'   => $stream,
            'urls'     => $urls,
            'channels' => $perChannel,
        ];
    }

    protected function fill(string $template, array $vars): string
    {
        return preg_replace_callback('/\{(\w+)\}/', function ($m) use ($vars) {
            return array_key_exists($m[1], $vars) ? (string) $vars[$m[1]] : $m[0];
        }, $template);
    }
}
