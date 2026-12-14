<?php
/**
 * GitHub Portfolio. An extension for the phpBB Forum Software package.
 *
 * @copyright (c) 2026 MundoPHPBB
 * @license GNU General Public License, version 2 (GPL-2.0)
 */

namespace mundophpbb\githubportfolio\service;

use phpbb\auth\auth;
use phpbb\db\driver\driver_interface;

class discussion_diagnostics
{
    public function __construct(protected driver_interface $db, protected auth $auth)
    {
    }

    public function inspect(array $targets, string $board_url): array
    {
        $checks = [];
        $topics = [];
        $posts = [];
        $board = parse_url($board_url) ?: [];
        foreach (array_unique($targets) as $target)
        {
            if ($target === '')
            {
                continue;
            }

            $reference = $this->local_reference($target, $board);
            $checks[$target] = $reference;
            if (is_array($reference))
            {
                if ($reference['post'])
                {
                    $posts[] = $reference['post'];
                }
                if ($reference['topic'])
                {
                    $topics[] = $reference['topic'];
                }
            }
        }

        $topic_rows = $topics ? $this->lookup(
            'SELECT t.topic_id, t.forum_id, t.topic_visibility, t.topic_moved_id
             FROM ' . TOPICS_TABLE . ' t
             WHERE ' . $this->db->sql_in_set('t.topic_id', array_unique($topics)),
            'topic_id'
        ) : [];
        $post_rows = $posts ? $this->lookup(
            'SELECT p.post_id, p.post_visibility, t.forum_id, t.topic_visibility, t.topic_moved_id
             FROM ' . POSTS_TABLE . ' p
             INNER JOIN ' . TOPICS_TABLE . ' t ON t.topic_id = p.topic_id
             WHERE ' . $this->db->sql_in_set('p.post_id', array_unique($posts)),
            'post_id'
        ) : [];

        foreach ($checks as $target => $reference)
        {
            if (!is_array($reference))
            {
                continue;
            }

            $post = $post_rows[$reference['post']] ?? null;
            $topic = $topic_rows[$reference['topic']] ?? null;
            if ($reference['post'] && (!$post || (int) $post['post_visibility'] !== ITEM_APPROVED))
            {
                $checks[$target] = $topic && $this->topic_status($topic) === 'ok' ? 'post_fallback' : ($post ? 'restricted' : 'missing');
                continue;
            }

            $checks[$target] = $this->topic_status($post ?? $topic);
        }
        return $checks;
    }

    private function local_reference(string $target, array $board): string|array
    {
        if (!repository_manager::valid_discussion($target))
        {
            return 'invalid';
        }
        if (ctype_digit($target))
        {
            $id = $this->positive_id($target);
            return $id ? ['topic' => $id, 'post' => 0] : 'invalid';
        }

        $url = parse_url($target);
        $script = rtrim($board['path'] ?? '', '/') . '/viewtopic.php';
        $path = $url['path'] ?? '';
        if (isset($url['host']))
        {
            $port = $url['port'] ?? (strtolower($url['scheme']) === 'https' ? 443 : 80);
            $board_port = $board['port'] ?? (strtolower($board['scheme'] ?? '') === 'https' ? 443 : 80);
            if (strcasecmp($url['host'], $board['host'] ?? '') !== 0 || $port !== $board_port || $path !== $script)
            {
                return 'unverified';
            }
        }
        elseif (ltrim($path, '/') !== 'viewtopic.php')
        {
            return 'unverified';
        }

        parse_str($url['query'] ?? '', $query);
        $topic = $this->positive_id($query['t'] ?? '');
        $post = $this->positive_id($query['p'] ?? '');

        return $topic || $post ? ['topic' => $topic, 'post' => $post] : 'invalid';
    }

    private function positive_id(mixed $value): int
    {
        if (!is_string($value) || !ctype_digit($value))
        {
            return 0;
        }
        $id = (int) $value;
        return $id > 0 && $id <= 2147483647 ? $id : 0;
    }

    private function lookup(string $sql, string $key): array
    {
        $result = $this->db->sql_query($sql);
        $rows = [];
        while ($row = $this->db->sql_fetchrow($result))
        {
            $rows[(int) $row[$key]] = $row;
        }
        $this->db->sql_freeresult($result);
        return $rows;
    }

    private function topic_status(?array $topic): string
    {
        if ($topic === null)
        {
            return 'missing';
        }
        if ((int) $topic['topic_visibility'] !== ITEM_APPROVED || !$this->auth->acl_get('f_read', (int) $topic['forum_id']))
        {
            return 'restricted';
        }
        return empty($topic['topic_moved_id']) ? 'ok' : 'moved';
    }
}
