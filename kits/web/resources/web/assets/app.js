// Browser terminal for the board: xterm.js over a websocket, 80x25 like a real BBS screen.
// Binary frames carry keystrokes and screen output; text frames carry JSON control messages, among
// them the board's file transfers (a download to save, or a file to pick for an upload).
//
// On a phone the whole 80x25 screen is scaled to fit, a key bar supplies the keys a phone keyboard
// lacks, and taps reach the board as mouse clicks (the board turns mouse tracking on), so menu
// items, list rows and "press any key" prompts can be tapped.

const COLS = 80;
const ROWS = 25;
const CELL_W = 8;
const CELL_H = 16;

// VGA palette in ANSI order.
const theme = {
    background: '#000000', foreground: '#aaaaaa', cursor: '#aaaaaa',
    black: '#000000', red: '#aa0000', green: '#00aa00', yellow: '#aa5500',
    blue: '#0000aa', magenta: '#aa00aa', cyan: '#00aaaa', white: '#aaaaaa',
    brightBlack: '#555555', brightRed: '#ff5555', brightGreen: '#55ff55', brightYellow: '#ffff55',
    brightBlue: '#5555ff', brightMagenta: '#ff55ff', brightCyan: '#55ffff', brightWhite: '#ffffff',
};

const statusLine = document.getElementById('status');
const reconnect = document.getElementById('reconnect');
const screen = document.querySelector('.screen');
const holder = document.getElementById('terminal');
const keys = document.getElementById('keys');
const touch = window.matchMedia('(pointer: coarse)').matches;
const encoder = new TextEncoder();
let socket = null;
let ctrlArmed = false;

const term = new Terminal({
    cols: COLS,
    rows: ROWS,
    fontFamily: '"Web437 IBM VGA 8x16", monospace',
    fontSize: CELL_H,
    lineHeight: 1,
    letterSpacing: 0,
    fontWeightBold: 'normal',
    drawBoldTextInBrightColors: true,
    cursorBlink: true,
    scrollback: 0,
    allowProposedApi: true,
    theme,
});

function send(data) {
    if (socket?.readyState === WebSocket.OPEN) {
        socket.send(encoder.encode(data));
    }
}

// --------------------------------------------------------------- fitting

// The space the screen may use: the visible part of the page (which shrinks while a phone
// keyboard is open), minus whatever sits above the screen and the key bar below it.
function available() {
    const viewport = window.visualViewport;
    const height = viewport ? viewport.height : window.innerHeight;
    const top = screen.getBoundingClientRect().top + (viewport ? viewport.offsetTop : 0) - (window.scrollY || 0);
    const style = getComputedStyle(screen);
    const padX = parseFloat(style.paddingLeft) + parseFloat(style.paddingRight) + 2;
    const padY = parseFloat(style.paddingTop) + parseFloat(style.paddingBottom) + 2;
    const beside = ! keys.hidden && getComputedStyle(keys).display === 'grid';
    const below = keys.hidden || beside ? 12 : keys.getBoundingClientRect().height + 12;
    const fullscreen = document.body.classList.contains('fullscreen');

    return {
        width: screen.clientWidth - padX,
        height: (fullscreen ? height : height - Math.max(0, top)) - padY - below,
    };
}

// Whole 16px or 32px steps keep the VGA font sharp; below 1x the screen is scaled down instead, so
// all 80 columns stay visible on a phone. Pinch zoom works on top of that.
function fit() {
    const { width, height } = available();
    const scale = Math.min(width / (COLS * CELL_W), height / (ROWS * CELL_H));
    const xterm = holder.querySelector('.xterm');

    if (scale >= 1) {
        term.options.fontSize = Math.min(2, Math.floor(scale)) * CELL_H;
        if (xterm) {
            xterm.style.transform = '';
        }
        holder.style.width = '';
        holder.style.height = '';

        return;
    }

    term.options.fontSize = CELL_H;

    if (xterm) {
        const factor = Math.max(0.3, scale);
        xterm.style.transformOrigin = '0 0';
        xterm.style.transform = `scale(${factor})`;
        holder.style.width = `${COLS * CELL_W * factor}px`;
        holder.style.height = `${ROWS * CELL_H * factor}px`;
    }
}

// ------------------------------------------------------------- connection

function connect() {
    reconnect.hidden = true;
    term.reset();
    statusLine.textContent = 'dialing…';

    const scheme = location.protocol === 'https:' ? 'wss' : 'ws';
    socket = new WebSocket(`${scheme}://${location.host}/ws`);
    socket.binaryType = 'arraybuffer';

    socket.onopen = () => {
        statusLine.textContent = 'connected';
        socket.send(JSON.stringify({ type: 'hello', cols: COLS, rows: ROWS }));

        if (! touch) {
            term.focus();
        }
    };

    socket.onmessage = (event) => {
        if (event.data instanceof ArrayBuffer) {
            term.write(new Uint8Array(event.data));
        } else if (typeof event.data === 'string') {
            control(event.data);
        }
    };

    socket.onclose = () => {
        statusLine.textContent = 'no carrier';
        reconnect.hidden = false;
        closeTransfer();
    };
}

term.onData((data) => {
    // Ctrl on the key bar applies to the next letter typed on the phone keyboard.
    if (ctrlArmed && data.length === 1 && /[a-z@\[\\\]^_]/i.test(data)) {
        setCtrl(false);
        send(String.fromCharCode(data.toUpperCase().charCodeAt(0) & 0x1f));

        return;
    }

    send(data);
});

reconnect.addEventListener('click', connect);

// ------------------------------------------------------------------- taps

// On a scaled screen xterm.js would work out the wrong cell from a tap (it uses its unscaled cell
// size), so taps are handled here: the cell comes from the screen's size on the page, and the click
// goes to the board in SGR form, as xterm.js sends a mouse click. Desktop mice keep xterm's own
// handling. Taps don't focus the terminal, so the phone keyboard stays closed while menus are used.
let lastPointer = 'mouse';

function mouseTracking() {
    const mode = term.modes?.mouseTrackingMode;

    return mode !== undefined && mode !== 'none';
}

holder.addEventListener('pointerdown', (event) => {
    lastPointer = event.pointerType;

    if (event.pointerType !== 'mouse') {
        event.preventDefault(); // no emulated mousedown/mouseup for xterm.js
    }
}, { capture: true });

holder.addEventListener('click', (event) => {
    if (lastPointer === 'mouse' || ! mouseTracking()) {
        return;
    }

    const rect = holder.querySelector('.xterm-screen').getBoundingClientRect();
    const col = Math.min(COLS, Math.max(1, Math.floor((event.clientX - rect.left) / (rect.width / COLS)) + 1));
    const line = Math.min(ROWS, Math.max(1, Math.floor((event.clientY - rect.top) / (rect.height / ROWS)) + 1));

    send(`\x1b[<0;${col};${line}M\x1b[<0;${col};${line}m`);
}, { capture: true });

// ---------------------------------------------------------------- key bar

const SEQUENCES = {
    esc: '\x1b',
    tab: '\t',
    up: '\x1b[A',
    down: '\x1b[B',
    right: '\x1b[C',
    left: '\x1b[D',
    enter: '\r',
    backspace: '\x7f',
};

function setCtrl(on) {
    ctrlArmed = on;
    keys.querySelector('[data-key="ctrl"]')?.setAttribute('aria-pressed', String(on));
}

function textarea() {
    return holder.querySelector('.xterm-helper-textarea');
}

// The phone keyboard stays closed while menus are tapped; the keyboard key opens and closes it.
function setKeyboard(open) {
    const input = textarea();

    if (! input) {
        return;
    }

    input.setAttribute('inputmode', open ? 'text' : 'none');
    keys.querySelector('[data-key="keyboard"]')?.setAttribute('aria-pressed', String(open));

    if (open) {
        input.blur();
        input.focus();
    } else {
        input.blur();
    }
}

async function setFullscreen(on) {
    document.body.classList.toggle('fullscreen', on);
    keys.querySelector('[data-key="fullscreen"]')?.setAttribute('aria-pressed', String(on));

    try {
        if (on && ! document.fullscreenElement && document.documentElement.requestFullscreen) {
            await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
        } else if (! on && document.fullscreenElement) {
            await document.exitFullscreen();
        }
    } catch {
        // iOS Safari has no element fullscreen; the full-page layout stands in for it.
    }

    requestAnimationFrame(fit);
}

document.addEventListener('fullscreenchange', () => {
    if (! document.fullscreenElement && document.body.classList.contains('fullscreen')) {
        setFullscreen(false);
    }
});

keys.addEventListener('pointerdown', (event) => event.preventDefault()); // keep focus where it is

keys.addEventListener('click', (event) => {
    const button = event.target.closest('button[data-key]');

    if (! button) {
        return;
    }

    const key = button.dataset.key;

    if (key === 'ctrl') {
        setCtrl(! ctrlArmed);
    } else if (key === 'keyboard') {
        setKeyboard(textarea()?.getAttribute('inputmode') === 'none');
    } else if (key === 'fullscreen') {
        setFullscreen(! document.body.classList.contains('fullscreen'));
    } else if (SEQUENCES[key]) {
        send(SEQUENCES[key]);
        setCtrl(false);
    }
});

// --------------------------------------------------------- file transfers

// The board sends {"type":"download"} or {"type":"upload"} when a caller picks a file to download
// or starts an upload; the links point at the web listener. Cancelling an upload sends Escape, the
// key the board is waiting for.
const transfer = document.getElementById('transfer');
let uploading = null;

function control(text) {
    let message;

    try {
        message = JSON.parse(text);
    } catch {
        return;
    }

    if (message.type === 'download') {
        showDownload(message);
    } else if (message.type === 'upload') {
        showUpload(message);
    } else if (message.type === 'transfer-cancel') {
        closeTransfer();
    }
}

function element(tag, props = {}, ...children) {
    const node = Object.assign(document.createElement(tag), props);
    node.append(...children);

    return node;
}

function bytes(size) {
    return size < 1024 ? `${size} B` : size < 1048576 ? `${(size / 1024).toFixed(1)} KB` : `${(size / 1048576).toFixed(1)} MB`;
}

function openTransfer(...children) {
    transfer.replaceChildren(...children);
    transfer.hidden = false;
}

function closeTransfer() {
    uploading?.abort();
    uploading = null;
    transfer.hidden = true;
    transfer.replaceChildren();

    if (! touch) {
        term.focus();
    }
}

function showDownload({ url, name, size }) {
    const save = element('a', { href: url, download: name, className: 'primary', textContent: 'Save file' });
    const close = element('button', { type: 'button', textContent: 'Close', onclick: closeTransfer });

    openTransfer(
        element('h3', { id: 'transfer-title', textContent: 'Download' }),
        element('p', {}, name, ' ', element('span', { className: 'dim', textContent: `(${bytes(size)})` })),
        element('p', { className: 'dim', textContent: 'Your browser should start saving it. If it doesn’t, use the button.' }),
        element('div', { className: 'actions' }, close, save),
    );
    save.click();
}

function showUpload({ url, label, maxBytes, accept }) {
    const input = element('input', { type: 'file', accept });
    const picked = element('span', { textContent: touch ? 'Tap to choose a file' : 'Choose a file or drop it here' });
    const drop = element('label', { className: 'drop' }, picked, input);
    const progress = element('progress', { value: 0, max: 1, hidden: true });
    const status = element('p', { role: 'status' });
    const cancel = element('button', {
        type: 'button',
        textContent: 'Cancel',
        onclick: () => {
            send('\x1b');
            closeTransfer();
        },
    });

    const start = (file) => {
        if (! file || uploading) {
            return;
        }

        if (file.size > maxBytes) {
            status.className = 'error';
            status.textContent = `${file.name} is larger than ${bytes(maxBytes)}.`;

            return;
        }

        picked.textContent = `${file.name} (${bytes(file.size)})`;
        status.className = '';
        status.textContent = 'Uploading…';
        progress.hidden = false;

        const xhr = new XMLHttpRequest();
        uploading = xhr;
        xhr.open('POST', `${url}?name=${encodeURIComponent(file.name)}`);
        xhr.upload.onprogress = (event) => {
            progress.value = event.loaded / (event.total || file.size);
        };
        xhr.onload = () => {
            let reply = {};

            try {
                reply = JSON.parse(xhr.responseText);
            } catch {
                // a proxy's error page
            }

            uploading = null;
            status.className = reply.ok ? 'ok' : 'error';
            status.textContent = reply.ok ? 'Received.' : (reply.message || 'The upload failed.');

            if (reply.ok) {
                setTimeout(closeTransfer, 700);
            } else {
                progress.hidden = true;
                cancel.textContent = 'Close';
                cancel.onclick = closeTransfer;
            }
        };
        xhr.onerror = () => {
            uploading = null;
            progress.hidden = true;
            status.className = 'error';
            status.textContent = 'The upload failed.';
        };
        xhr.send(file);
    };

    input.addEventListener('change', () => start(input.files[0]));
    drop.addEventListener('dragover', (event) => {
        event.preventDefault();
        drop.classList.add('over');
    });
    drop.addEventListener('dragleave', () => drop.classList.remove('over'));
    drop.addEventListener('drop', (event) => {
        event.preventDefault();
        drop.classList.remove('over');
        start(event.dataTransfer.files[0]);
    });

    openTransfer(
        element('h3', { id: 'transfer-title', textContent: `Upload to ${label}` }),
        element('p', { className: 'dim', textContent: `Up to ${bytes(maxBytes)}${accept ? ` · ${accept.replaceAll(',', ' ')}` : ''}` }),
        drop,
        progress,
        status,
        element('div', { className: 'actions' }, cancel),
    );
}

transfer.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
        event.stopPropagation();
        transfer.querySelector('.actions button')?.click();
    }
});

// ---------------------------------------------------------------- sidebar

document.querySelectorAll('code[data-address]').forEach((code) => {
    if (! code.dataset.address) {
        code.remove();
        return;
    }

    code.addEventListener('click', () => navigator.clipboard?.writeText(code.textContent));
});

const list = (id, items, render) => {
    const ol = document.getElementById(id);
    ol.replaceChildren(...(items.length ? items.map(render) : [Object.assign(document.createElement('li'), { className: 'empty', textContent: '—' })]));
};

const row = (who, what) => {
    const li = document.createElement('li');
    li.append(Object.assign(document.createElement('span'), { className: 'who', textContent: who }));
    li.append(Object.assign(document.createElement('span'), { className: 'what', textContent: what }));

    return li;
};

const ago = (iso) => {
    const s = Math.max(0, (Date.now() - Date.parse(iso)) / 1000);

    return s < 60 ? 'now' : s < 3600 ? `${Math.floor(s / 60)}m` : s < 86400 ? `${Math.floor(s / 3600)}h` : `${Math.floor(s / 86400)}d`;
};

async function refresh() {
    try {
        const [statusData, callers, oneliners] = await Promise.all(
            ['/api/status', '/api/last-callers', '/api/oneliners'].map((url) => fetch(url).then((r) => r.json())),
        );

        list('online', statusData.online, (s) => row(`${s.node} ${s.handle}`, s.activity));
        list('callers', callers, (c) => row(c.handle ?? '?', `${c.via} ${ago(c.at)}`));
        list('oneliners', oneliners, (o) => row(o.handle, o.text));
        document.getElementById('stats').innerHTML =
            `<span><b>${statusData.stats.users}</b> users</span><span><b>${statusData.stats.calls}</b> calls</span><span><b>${statusData.stats.messages}</b> msgs</span>`;
    } catch {
        // the board may be restarting
    }
}

// ------------------------------------------------------------------ start

keys.hidden = ! touch;

document.fonts.load('16px "Web437 IBM VGA 8x16"').finally(() => {
    term.open(holder);

    if (touch) {
        const input = textarea();
        input?.setAttribute('inputmode', 'none');
        input?.setAttribute('enterkeyhint', 'send');
    }

    fit();
    connect();
});

window.addEventListener('resize', fit);
window.addEventListener('orientationchange', () => setTimeout(fit, 150));
window.visualViewport?.addEventListener('resize', fit);

refresh();
setInterval(refresh, 15000);
