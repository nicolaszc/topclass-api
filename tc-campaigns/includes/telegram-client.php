<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks whether Telegram broadcast channel Bot API credentials are configured in wp-config.php.
 */
function mp_campaigns_tg_channel_is_configured() {
    $cfg = mp_campaigns_get_tg_channel_config();
    return ($cfg['bot_token'] !== '' && $cfg['channel_id'] !== '');
}

/**
 * Publishes a post (text, single photo, album of 2-4 photos, or video) to the configured Telegram channel.
 *
 * @param string   $text       Caption / message body.
 * @param string[] $image_urls Public HTTPS image URLs.
 * @param string   $video_url  Public HTTPS video URL.
 * @return array{id: string, url: string}|WP_Error
 */
function mp_campaigns_tg_publish_channel($text, $image_urls = array(), $video_url = '') {
    if (!mp_campaigns_tg_channel_is_configured()) {
        return new WP_Error('tg_not_configured', 'Faltan credenciales de canal Telegram en wp-config.php (MP_TG_CHANNEL_BOT_TOKEN / MP_TG_CHANNEL_ID).');
    }

    $cfg        = mp_campaigns_get_tg_channel_config();
    $base_api   = 'https://api.telegram.org/bot' . $cfg['bot_token'] . '/';
    $chat_id    = $cfg['channel_id'];
    $clean_text = trim((string) $text);
    $image_urls = array_values(array_filter(array_map('esc_url_raw', (array) $image_urls)));
    $video_url  = esc_url_raw(trim((string) $video_url));

    if ($video_url !== '') {
        $endpoint = $base_api . 'sendVideo';
        $body     = array(
            'chat_id' => $chat_id,
            'video'   => $video_url,
            'caption' => mb_substr($clean_text, 0, 1024),
        );
    } elseif (count($image_urls) >= 2) {
        $endpoint = $base_api . 'sendMediaGroup';
        $media    = array();
        foreach (array_slice($image_urls, 0, 4) as $idx => $img_url) {
            $item = array(
                'type'  => 'photo',
                'media' => $img_url,
            );
            if ($idx === 0 && $clean_text !== '') {
                $item['caption'] = mb_substr($clean_text, 0, 1024);
            }
            $media[] = $item;
        }
        $body = array(
            'chat_id' => $chat_id,
            'media'   => wp_json_encode($media),
        );
    } elseif (count($image_urls) === 1) {
        $endpoint = $base_api . 'sendPhoto';
        $body     = array(
            'chat_id' => $chat_id,
            'photo'   => $image_urls[0],
            'caption' => mb_substr($clean_text, 0, 1024),
        );
    } else {
        if ($clean_text === '') {
            return new WP_Error('tg_empty', 'La publicación para Telegram no tiene texto ni medios.');
        }
        $endpoint = $base_api . 'sendMessage';
        $body     = array(
            'chat_id'                  => $chat_id,
            'text'                     => mb_substr($clean_text, 0, 4096),
            'disable_web_page_preview' => 'false',
        );
    }

    $res = wp_remote_post($endpoint, array(
        'timeout' => 25,
        'body'    => $body,
    ));

    if (is_wp_error($res)) {
        return $res;
    }

    $code = (int) wp_remote_retrieve_response_code($res);
    $json = json_decode((string) wp_remote_retrieve_body($res), true);

    if ($code < 200 || $code >= 300 || !is_array($json) || empty($json['ok'])) {
        $desc = is_array($json) && !empty($json['description']) ? (string) $json['description'] : ('HTTP ' . $code);
        return new WP_Error('tg_api_error', 'Error publicando en canal Telegram: ' . $desc);
    }

    $msg_id = '';
    if (isset($json['result']['message_id'])) {
        $msg_id = (string) $json['result']['message_id'];
    } elseif (isset($json['result'][0]['message_id'])) {
        $msg_id = (string) $json['result'][0]['message_id'];
    }

    return array(
        'id'  => $msg_id,
        'url' => '',
    );
}
