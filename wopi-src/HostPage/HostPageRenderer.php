<?php

declare(strict_types=1);

namespace A4\WopiHost\HostPage;

/**
 * The WOPI host page.
 *
 * - the token goes in a POST form (access_token, access_token_ttl), NEVER in
 *   the iframe URL, so it stays out of history, Referer and proxy logs;
 * - the iframe is created by script and the form submitted right away: a
 *   markup iframe is reloaded by back/forward and bookmarks (double load ->
 *   "file locked", "token expired");
 * - sandbox + allow (clipboard; extended permissions on request), fullscreen;
 * - no-cache headers;
 * - wd* parameters of the host-page URL are passed to the action URL as is;
 *   wdPreviousSession / wdPreviousCorrelation are then removed from the
 *   address bar with history.replaceState;
 * - postMessage: messages are accepted only from the editor origin; the host
 *   sends Host_PostmessageReady; UI_Close navigates to CloseUrl.
 */
final class HostPageRenderer
{
    private const SANDBOX = 'allow-scripts allow-same-origin allow-forms allow-popups allow-top-navigation allow-popups-to-escape-sandbox';
    private const SANDBOX_EXTRA = ' allow-downloads allow-modals';

    public function render(HostPageOptions $o): HostPage
    {
        $actionUrl = $this->withWdParams($o->actionUrl, $o->wdParams);
        $origin = $o->editorOrigin ?? self::origin($actionUrl);
        if ($origin === null) {
            throw new \InvalidArgumentException('Action URL must be absolute');
        }

        $fields = ['access_token' => $o->accessToken, 'access_token_ttl' => (string) $o->accessTokenTtl];
        if ($o->userId !== null) {
            $fields['user_id'] = $o->userId;
        }
        if ($o->ownerId !== null) {
            $fields['owner_id'] = $o->ownerId;
        }
        foreach ($o->extraFormFields as $k => $v) {
            if (!isset($fields[$k])) {
                $fields[$k] = $v;
            }
        }
        $sandboxExtra = $o->extendedIframePermissions
            ? self::SANDBOX_EXTRA
            : ($o->allowModals ? ' allow-modals' : '');
        $editButton = '';
        if ($o->editUrl !== null) {
            $editLabel = str_starts_with(strtolower($o->lang), 'ru')
                ? 'Редактировать'
                : 'Edit';
            $editButton = '<a id="edit_in_new_window" href="' . self::e($o->editUrl)
                . '" target="_blank" rel="noopener noreferrer">' . self::e($editLabel) . '</a>';
        }

        $inputs = '';
        foreach ($fields as $name => $value) {
            $inputs .= '<input type="hidden" name="' . self::e((string) $name) . '" value="' . self::e((string) $value) . '">';
        }

        $config = [
            'origin' => $origin,
            'closeUrl' => $o->closeUrl,
            'sessionEndUrl' => $o->sessionEndUrl,
            'tokenExpiresAt' => $o->accessTokenTtl,
            'expiryWarning' => str_starts_with(strtolower($o->lang), 'ru')
                ? 'Срок сессии истёк. Скопируйте несохранённые изменения и откройте файл заново.'
                : 'The editing session has expired. Copy any unsaved changes and reopen the file.',
            'sandbox' => self::SANDBOX . $sandboxExtra,
            'allow' => $o->extendedIframePermissions
                ? "clipboard-read *; clipboard-write *; autoplay; camera; microphone; display-capture"
                // The editor origin by name, not 'src': the frame is navigated by the POST form and
                // has no src attribute, so 'src' resolves to about:blank and the editor gets no
                // clipboard at all (seen live with SumSheet, П1.5).
                : "clipboard-read {$origin}; clipboard-write {$origin}",
            'title' => $o->title,
        ];
        $json = json_encode($config, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $nonce = $o->cspNonce !== null ? ' nonce="' . self::e($o->cspNonce) . '"' : '';
        $favicon = $o->faviconUrl !== null ? '<link rel="shortcut icon" href="' . self::e($o->faviconUrl) . '">' : '';

        $html = <<<HTML
<!DOCTYPE html>
<html lang="{$this->lang($o->lang)}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<meta name="referrer" content="no-referrer">
<title>{$this->title($o->title)}</title>
{$favicon}
<style{$nonce}>html,body{margin:0;padding:0;height:100%;overflow:hidden;-ms-content-zooming:none}#office_frame{width:100%;height:100%;position:absolute;top:0;left:0;right:0;bottom:0;margin:0;border:none;display:block}#token_expiry_warning{display:none;position:fixed;z-index:2147483647;left:16px;right:16px;top:16px;padding:14px 18px;border-radius:8px;background:#8b1e1e;color:#fff;font:600 15px/1.35 system-ui,sans-serif;box-shadow:0 4px 20px rgba(0,0,0,.35)}#edit_in_new_window{position:fixed;z-index:2147483646;top:4px;right:12px;padding:7px 12px;border:1px solid #1158c7;border-radius:6px;background:#1f6feb;color:#fff;font:600 13px/1.2 system-ui,sans-serif;text-decoration:none;box-shadow:0 2px 8px rgba(0,0,0,.25)}#edit_in_new_window:hover{background:#1158c7}#edit_in_new_window:focus-visible{outline:2px solid #fff;outline-offset:2px}</style>
</head>
<body>
<div id="token_expiry_warning" role="alert" aria-live="assertive"></div>
{$editButton}
<form id="office_form" name="office_form" target="office_frame" action="{$this->e($actionUrl)}" method="post">{$inputs}</form>
<span id="frameholder"></span>
<script{$nonce}>
(function () {
  var cfg = {$json};
  var holder = document.getElementById('frameholder');
  var frame = document.createElement('iframe');
  frame.name = 'office_frame';
  frame.id = 'office_frame';
  frame.title = cfg.title || 'Office';
  frame.setAttribute('allowfullscreen', 'true');
  frame.setAttribute('sandbox', cfg.sandbox);
  frame.setAttribute('allow', cfg.allow);
  holder.parentNode.replaceChild(frame, holder);
  var expiryWarning = document.getElementById('token_expiry_warning');
  function showExpiryWarning() {
    expiryWarning.textContent = cfg.expiryWarning;
    expiryWarning.style.display = 'block';
  }
  var expiryDelay = Number(cfg.tokenExpiresAt) - Date.now();
  window.setTimeout(showExpiryWarning, Math.max(0, expiryDelay));
  function send(id, values) {
    if (!frame.contentWindow) { return; }
    frame.contentWindow.postMessage(JSON.stringify({MessageId: id, SendTime: Date.now(), Values: values || {}}), cfg.origin);
  }
  var sessionEnded = false;
  function endSession() {
    if (sessionEnded || !cfg.sessionEndUrl) { return; }
    sessionEnded = true;
    var token = document.querySelector('input[name="access_token"]');
    if (!token) { return; }
    var body = new FormData();
    body.append('access_token', token.value);
    if (navigator.sendBeacon) {
      navigator.sendBeacon(cfg.sessionEndUrl, body);
    } else {
      fetch(cfg.sessionEndUrl, {method: 'POST', body: body, credentials: 'same-origin', keepalive: true}).catch(function () {});
    }
  }
  window.addEventListener('message', function (e) {
    if (e.origin !== cfg.origin || e.source !== frame.contentWindow) { return; }
    var msg = e.data;
    if (typeof msg === 'string') { try { msg = JSON.parse(msg); } catch (x) { return; } }
    if (!msg || typeof msg.MessageId !== 'string') { return; }
    if (msg.MessageId === 'App_LoadingStatus') {
      frame.setAttribute('data-loaded', 'true');
    } else if (msg.MessageId === 'UI_Close') {
      endSession();
      if (cfg.closeUrl) { window.location.href = cfg.closeUrl; }
    }
  }, false);
  // pagehide is not a completed editor session: F1/A4 may still be flushing
  // the final PutFile after the host page starts unloading. Revoking here races
  // that write. UI_Close is the completion signal; abandoned tabs are bounded
  // by the finite token TTL and get an explicit warning when it expires.
  frame.addEventListener('load', function () { send('Host_PostmessageReady', {}); });
  document.getElementById('office_form').submit();
  try {
    var u = new URL(window.location.href);
    if (u.searchParams.has('wdPreviousSession') || u.searchParams.has('wdPreviousCorrelation')) {
      u.searchParams.delete('wdPreviousSession');
      u.searchParams.delete('wdPreviousCorrelation');
      window.history.replaceState(window.history.state, document.title, u.toString());
    }
  } catch (x) {}
})();
</script>
</body>
</html>
HTML;

        return new HostPage($html, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Pragma' => 'no-cache',
            'Expires' => '-1',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** @param array<string, string> $wd */
    private function withWdParams(string $url, array $wd): string
    {
        $pairs = [];
        foreach ($wd as $k => $v) {
            if (preg_match('/^wd[A-Za-z0-9]+$/D', (string) $k) === 1) {
                $pairs[] = rawurlencode((string) $k) . '=' . rawurlencode((string) $v);
            }
        }
        if ($pairs === []) {
            return $url;
        }

        return $url . (str_contains($url, '?') ? (str_ends_with($url, '?') || str_ends_with($url, '&') ? '' : '&') : '?') . implode('&', $pairs);
    }

    public static function origin(string $url): ?string
    {
        $p = parse_url($url);
        if (!is_array($p) || !isset($p['scheme'], $p['host'])) {
            return null;
        }
        $scheme = strtolower($p['scheme']);
        $port = isset($p['port']) && !(($scheme === 'https' && $p['port'] === 443) || ($scheme === 'http' && $p['port'] === 80)) ? ':' . $p['port'] : '';

        return $scheme . '://' . strtolower($p['host']) . $port;
    }

    /** HTML attribute/text escaping; callable as $this->e() inside the heredoc. */
    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    private function title(string $t): string
    {
        return self::e($t);
    }

    private function lang(string $l): string
    {
        return preg_match('/^[A-Za-z]{2,3}(-[A-Za-z0-9]{2,8})*$/D', $l) === 1 ? $l : 'en';
    }
}
