// Browser terminal for the board: xterm.js over a websocket, 80x25 like a real BBS screen.
// Binary frames carry keystrokes and screen output; text frames carry JSON control messages.

const COLS = 80;
const ROWS = 25;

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
const encoder = new TextEncoder();
let socket = null;

function fontSize() {
    const box = document.querySelector('.screen').getBoundingClientRect();
    const byWidth = Math.floor((box.width - 30) / COLS / 8) * 16;
    const byHeight = Math.floor((window.innerHeight - 140) / ROWS / 16) * 16;

    return Math.max(16, Math.min(byWidth, byHeight, 32));
}

const term = new Terminal({
    cols: COLS,
    rows: ROWS,
    fontFamily: '"Web437 IBM VGA 8x16", monospace',
    fontSize: 16,
    lineHeight: 1,
    letterSpacing: 0,
    fontWeightBold: 'normal',
    drawBoldTextInBrightColors: true,
    cursorBlink: true,
    scrollback: 0,
    allowProposedApi: true,
    theme,
});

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
        term.focus();
    };

    socket.onmessage = (event) => {
        if (event.data instanceof ArrayBuffer) {
            term.write(new Uint8Array(event.data));
        }
    };

    socket.onclose = () => {
        statusLine.textContent = 'no carrier';
        reconnect.hidden = false;
    };
}

term.onData((data) => {
    if (socket?.readyState === WebSocket.OPEN) {
        socket.send(encoder.encode(data));
    }
});

reconnect.addEventListener('click', connect);

document.querySelectorAll('code[data-address]').forEach((code) => {
    if (!code.dataset.address) {
        code.remove();
        return;
    }

    code.addEventListener('click', () => navigator.clipboard?.writeText(code.textContent));
});

// Sidebar: who's online, last callers, oneliners.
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

document.fonts.load('16px "Web437 IBM VGA 8x16"').finally(() => {
    term.open(document.getElementById('terminal'));
    term.options.fontSize = fontSize();
    connect();
});

window.addEventListener('resize', () => {
    term.options.fontSize = fontSize();
});

refresh();
setInterval(refresh, 15000);
