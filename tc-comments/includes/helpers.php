<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Finds a provider user by numeric ID, user_login, or user_nicename.
 */
function mp_comments_find_provider($identifier) {
    $config = mp_comments_get_config();
    $user   = false;

    if (is_numeric($identifier)) {
        $user = get_user_by('id', absint($identifier));
    } else {
        $raw  = (string) $identifier;
        $slug = sanitize_title($raw);
        $user = get_user_by('login', $raw);
        if (!$user && $slug !== '') {
            $user = get_user_by('slug', $slug);
        }
    }

    if (!$user || !in_array($config['provider_role'], (array) $user->roles, true)) {
        return null;
    }

    return $user;
}

/**
 * Computes 0-based nesting depth of a comment (0 = root, 3 = 4th level).
 * Guarded against potential parent cycles.
 */
function mp_comments_get_depth($comment_id) {
    $depth   = 0;
    $current = absint($comment_id);
    $visited = array();

    while ($current > 0) {
        if (isset($visited[$current])) {
            break;
        }
        $visited[$current] = true;

        $comment = get_comment($current);
        if (!$comment) {
            break;
        }

        $parent_id = (int) $comment->comment_parent;
        if ($parent_id <= 0) {
            break;
        }

        $depth++;
        $current = $parent_id;
    }

    return $depth;
}

/**
 * Resolves a user's configured avatar URL (profile photo or custom avatar meta).
 * Returns null when not configured (avoiding slow third-party Gravatar lookups).
 */
function mp_comments_resolve_user_avatar($user_id, $is_provider = false) {
    $user_id = absint($user_id);
    if ($user_id < 1) {
        return null;
    }

    $keys = $is_provider
        ? array('provider_image', 'vendor_image', 'custom_avatar', 'avatar_personalizado')
        : array('custom_avatar', 'avatar_personalizado', 'provider_image');

    foreach ($keys as $key) {
        $raw = get_user_meta($user_id, $key, true);
        if (empty($raw)) {
            continue;
        }

        if (is_array($raw)) {
            if (!empty($raw['ID']) && is_numeric($raw['ID'])) {
                $raw = (int) $raw['ID'];
            } elseif (!empty($raw['url']) && is_string($raw['url'])) {
                return esc_url_raw($raw['url']);
            } else {
                continue;
            }
        }

        $trimmed = is_string($raw) ? trim($raw) : $raw;
        if (is_numeric($trimmed)) {
            $attachment_id = (int) $trimmed;
            if ($attachment_id < 1) {
                continue;
            }
            if (function_exists('mp_providers_extract_image_url')) {
                $url = mp_providers_extract_image_url($attachment_id, 'card-thumb');
                if ($url) {
                    return $url;
                }
            } else {
                $url = wp_get_attachment_image_url($attachment_id, 'card-thumb');
                if (!$url) {
                    $url = wp_get_attachment_image_url($attachment_id, 'full');
                }
                if ($url) {
                    return esc_url_raw($url);
                }
            }
        } elseif (is_string($trimmed) && $trimmed !== '') {
            return esc_url_raw($trimmed);
        }
    }

    return null;
}

/**
 * Formats a single comment into a safe public payload (never exposes email or IP).
 */
function mp_comments_format_item($comment, $provider_id, $depth = 0) {
    $raw_date = !empty($comment->comment_date_gmt) && $comment->comment_date_gmt !== '0000-00-00 00:00:00'
        ? $comment->comment_date_gmt
        : (isset($comment->comment_date) ? $comment->comment_date : '');

    $timestamp   = $raw_date !== '' ? strtotime($raw_date . ' UTC') : false;
    $created_at  = $timestamp !== false ? gmdate('c', $timestamp) : gmdate('c');
    $is_provider = ((int) $comment->user_id > 0 && (int) $comment->user_id === (int) $provider_id);
    $avatar_uid  = $is_provider ? (int) $provider_id : (int) $comment->user_id;

    return array(
        'id'           => (int) $comment->comment_ID,
        'parentId'     => (int) $comment->comment_parent,
        'depth'        => (int) $depth,
        'authorName'   => (string) $comment->comment_author,
        'authorAvatar' => mp_comments_resolve_user_avatar($avatar_uid, $is_provider),
        'isProvider'   => $is_provider,
        'content'      => (string) $comment->comment_content,
        'createdAt'    => $created_at,
        'replies'      => array(),
    );
}

/**
 * Recursively sorts replies chronologically (ASC) and caps depth.
 */
function mp_comments_sort_replies_recursive(&$nodes) {
    usort($nodes, function ($a, $b) {
        $ta = strtotime((string) $a['createdAt']) ?: 0;
        $tb = strtotime((string) $b['createdAt']) ?: 0;
        if ($ta === $tb) {
            return $a['id'] <=> $b['id'];
        }
        return $ta <=> $tb;
    });

    foreach ($nodes as &$node) {
        if (!empty($node['replies'])) {
            mp_comments_sort_replies_recursive($node['replies']);
        }
    }
    unset($node);
}

/**
 * Builds a nested comment tree capped at $max_depth (0..$max_depth - 1).
 * Roots are sorted newest-first (DESC); replies are sorted chronologically (ASC).
 *
 * @return array{comments: array<int, array<string, mixed>>, totalCount: int}
 */
function mp_comments_build_tree($comments, $provider_id, $max_depth = 4) {
    $max_depth = max(1, (int) $max_depth);
    $by_id     = array();
    $children  = array();

    foreach ($comments as $comment) {
        $cid = (int) $comment->comment_ID;
        $pid = (int) $comment->comment_parent;
        $by_id[$cid] = $comment;
        if (!isset($children[$pid])) {
            $children[$pid] = array();
        }
        $children[$pid][] = $cid;
    }

    $total = 0;

    $build_node = function ($cid, $depth) use (&$build_node, $by_id, $children, $provider_id, $max_depth, &$total) {
        $comment = $by_id[$cid];
        $node    = mp_comments_format_item($comment, $provider_id, $depth);
        $total++;

        if ($depth < ($max_depth - 1) && !empty($children[$cid])) {
            foreach ($children[$cid] as $child_id) {
                $node['replies'][] = $build_node($child_id, $depth + 1);
            }
        }

        return $node;
    };

    $roots = array();
    if (!empty($children[0])) {
        foreach ($children[0] as $root_id) {
            $roots[] = $build_node($root_id, 0);
        }
    }

    // Roots newest-first (DESC)
    usort($roots, function ($a, $b) {
        $ta = strtotime((string) $a['createdAt']) ?: 0;
        $tb = strtotime((string) $b['createdAt']) ?: 0;
        if ($ta === $tb) {
            return $b['id'] <=> $a['id'];
        }
        return $tb <=> $ta;
    });

    // Replies oldest-first (ASC) for natural conversation flow
    foreach ($roots as &$root) {
        if (!empty($root['replies'])) {
            mp_comments_sort_replies_recursive($root['replies']);
        }
    }
    unset($root);

    return array(
        'comments'   => $roots,
        'totalCount' => $total,
    );
}

/**
 * Extracts best-effort client IP address for rate limiting.
 */
function mp_comments_client_ip() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip    = trim((string) $parts[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }

    $remote = isset($_SERVER['REMOTE_ADDR']) ? trim((string) $_SERVER['REMOTE_ADDR']) : '';
    return filter_var($remote, FILTER_VALIDATE_IP) ? $remote : '0.0.0.0';
}

/**
 * Checks and increments per-IP rate limit using WordPress transients.
 * Returns true if the request is allowed, false if rate-limited.
 */
function mp_comments_check_rate_limit($ip) {
    $config = mp_comments_get_config();
    $max    = (int) $config['rate_limit_max'];
    $window = (int) $config['rate_limit_window'];
    $key    = 'mp_cm_rl_' . md5((string) $ip);

    $count = (int) get_transient($key);
    if ($count >= $max) {
        return false;
    }

    set_transient($key, $count + 1, $window);
    return true;
}

/**
 * Returns the provider's canonical slug.
 */
function mp_comments_provider_slug($user) {
    return sanitize_title(!empty($user->user_nicename) ? $user->user_nicename : $user->user_login);
}

/**
 * Checks whether the current WP user can moderate comments for a given provider ID.
 */
function mp_comments_user_can_moderate($provider_id) {
    if (current_user_can('manage_options')) {
        return true;
    }

    $current_user = wp_get_current_user();
    if (!$current_user || $current_user->ID < 1) {
        return false;
    }

    $config = mp_comments_get_config();
    if (!in_array($config['provider_role'], (array) $current_user->roles, true)) {
        return false;
    }

    return (int) $current_user->ID === (int) $provider_id;
}
