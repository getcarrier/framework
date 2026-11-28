<?php

declare(strict_types=1);

namespace Carrier\Files;

/** The page an upload link opens for callers on telnet, SSH or rlogin. */
final class UploadPage
{
    public static function render(string $board, UploadRules $rules, string $action): string
    {
        $e = static fn (string $text) => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5);
        $types = $rules->extensions === [] ? 'any type' : implode(' ', array_map(static fn (string $x) => '.' . $x, $rules->extensions));
        $config = json_encode(['action' => $action, 'max' => $rules->maxBytes], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);

        return <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
            <meta charset="utf-8">
            <meta name="viewport" content="width=device-width, initial-scale=1">
            <meta name="robots" content="noindex">
            <title>Upload · {$e($board)}</title>
            <style>
            :root { color-scheme: dark; --blue: #0000aa; --cyan: #55ffff; --grey: #aaaaaa; --dim: #555555; }
            * { box-sizing: border-box; }
            body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #000; color: var(--grey);
                   font: 16px/1.5 Inter, system-ui, -apple-system, "Segoe UI", sans-serif; }
            main { width: min(480px, 100%); border: 1px solid #222; background: #0a0a0a; }
            header { background: var(--blue); color: #fff; padding: 10px 16px; font-weight: 600; }
            section { padding: 20px 16px; display: grid; gap: 14px; }
            h1 { margin: 0; font-size: 20px; color: #fff; font-weight: 600; }
            p { margin: 0; }
            .limits { color: var(--dim); font-size: 14px; }
            .drop { display: grid; place-items: center; min-height: 120px; padding: 16px; border: 1px dashed var(--dim); text-align: center; cursor: pointer; }
            .drop.over { border-color: var(--cyan); color: #fff; }
            input[type=file] { display: none; }
            button { font: inherit; padding: 10px 16px; border: 0; background: var(--blue); color: #fff; cursor: pointer; }
            button:disabled { background: #222; color: var(--dim); cursor: default; }
            progress { width: 100%; height: 8px; accent-color: var(--cyan); }
            .status { min-height: 1.5em; }
            .status.error { color: #ff5555; }
            .status.ok { color: #55ff55; }
            </style>
            </head>
            <body>
            <main>
            <header>{$e($board)}</header>
            <section>
            <h1>Upload to {$e($rules->label)}</h1>
            <p class="limits">Up to {$e(FileName::size($rules->maxBytes))} · {$e($types)}</p>
            <label class="drop" id="drop"><span id="picked">Choose a file or drop it here</span><input type="file" id="file" accept="{$e($rules->accept())}"></label>
            <button id="send" disabled>Upload</button>
            <progress id="progress" value="0" max="1" hidden></progress>
            <p class="status" id="status" role="status"></p>
            </section>
            </main>
            <script>
            const config = {$config};
            const input = document.getElementById('file');
            const drop = document.getElementById('drop');
            const send = document.getElementById('send');
            const progress = document.getElementById('progress');
            const status = document.getElementById('status');
            let file = null;

            function pick(chosen) {
                file = chosen;
                document.getElementById('picked').textContent = file ? file.name + ' (' + Math.ceil(file.size / 1024) + ' KB)' : 'Choose a file or drop it here';
                status.textContent = file && file.size > config.max ? 'That file is too large.' : '';
                status.className = 'status' + (status.textContent ? ' error' : '');
                send.disabled = ! file || file.size > config.max;
            }

            input.addEventListener('change', () => pick(input.files[0] || null));
            drop.addEventListener('dragover', (event) => { event.preventDefault(); drop.classList.add('over'); });
            drop.addEventListener('dragleave', () => drop.classList.remove('over'));
            drop.addEventListener('drop', (event) => { event.preventDefault(); drop.classList.remove('over'); pick(event.dataTransfer.files[0] || null); });

            send.addEventListener('click', () => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', config.action + '?name=' + encodeURIComponent(file.name));
                xhr.upload.onprogress = (event) => { progress.value = event.loaded / (event.total || file.size); };
                xhr.onload = () => {
                    let reply = {};
                    try { reply = JSON.parse(xhr.responseText); } catch {}
                    status.textContent = reply.message || (xhr.status === 200 ? 'Received.' : 'The upload failed.');
                    status.className = 'status ' + (reply.ok ? 'ok' : 'error');
                    progress.hidden = ! reply.ok;
                };
                xhr.onerror = () => { status.textContent = 'The upload failed.'; status.className = 'status error'; };
                send.disabled = true;
                progress.hidden = false;
                status.textContent = 'Uploading…';
                status.className = 'status';
                xhr.send(file);
            });
            </script>
            </body>
            </html>
            HTML;
    }
}
