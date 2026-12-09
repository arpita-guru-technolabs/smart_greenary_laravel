// Web chat panel (admin <-> seller, admin <-> user) using Firestore + Firebase Storage.
// Used by resources/views/admin/chat/_chat-modal.blade.php.
import { initializeApp, getApps, getApp } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-app.js";
import { getAuth, signInWithCustomToken } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-auth.js";
import {
    getFirestore, collection, doc, addDoc, setDoc, query, orderBy, onSnapshot, serverTimestamp,
    getDocs, limit, startAfter
} from "https://www.gstatic.com/firebasejs/11.0.1/firebase-firestore.js";
import { getStorage, ref, uploadBytes, getDownloadURL } from "https://www.gstatic.com/firebasejs/11.0.1/firebase-storage.js";

const panel = document.getElementById('chatPanel');
if (panel) init(panel);

function init(panel) {
    const SOLO = panel.dataset.solo === '1';          // seller page: one chat with Admin
    const INBOX = panel.dataset.inbox === '1';        // admin "Chats" inbox: list on the left
    const MY_ROLE = panel.dataset.myRole;             // 'admin' | 'seller'
    const TOKEN_URL = panel.dataset.tokenUrl;
    const ME = { name: panel.dataset.meName || 'Me', avatar: panel.dataset.meAvatar || null };

    const MAX_FILES = 5;
    const MAX_BYTES = 10 * 1024 * 1024;
    const ALLOWED = /^(image\/|application\/pdf$|application\/msword$|application\/vnd\.openxmlformats-officedocument\.|application\/vnd\.ms-excel$|text\/csv$|text\/plain$)/;

    const backdropEl = document.getElementById('chatBackdrop');
    const closeEl = document.getElementById('chatClose');
    const messagesEl = document.getElementById('chatMessages');
    const headerAvatarEl = document.getElementById('chatHeaderAvatar');
    const nameEl = document.getElementById('chatModalName');
    const typeEl = document.getElementById('chatModalType');
    const formEl = document.getElementById('chatForm');
    const inputEl = document.getElementById('chatInput');
    const fileEl = document.getElementById('chatFiles');
    const attachBtn = document.getElementById('chatAttachBtn');
    const sendBtn = formEl.querySelector('.chat-send');
    const previewEl = document.getElementById('chatPreview');
    const infoEl = document.getElementById('chatAttachInfo');
    const statusEl = document.getElementById('chatStatus');
    const inboxItemsEl = document.getElementById('inboxItems');
    const inboxSearchEl = document.getElementById('inboxSearch');

    let fb = null;            // { db, storage, uid, chatId }
    let fbPromise = null;     // single sign-in shared by all actions
    let current = null;       // { chatId, name, avatar, type }
    let unsubscribe = null;
    let messages = [];
    let pending = [];         // { file, name, size, isImage, url }
    let sending = false;
    const PAGE = 3;          // messages per page (latest first, older on scroll up)
    let msgMap = new Map();   // id -> message snapshot, for the open chat
    let msgCollection = null; // collection ref of the open chat
    let hasOlder = true;
    let loadingOlder = false;
    let firstSnapshot = true;
    let session = 0;          // changes when another chat is opened (ignores stale loads)
    let chatList = [];        // inbox: all chats, newest first
    let activeChatId = null;  // inbox: highlighted chat

    // ---------- helpers ----------

    function showStatus(text) {
        statusEl.textContent = text || '';
        statusEl.style.display = text ? 'block' : 'none';
    }

    function avatarNode(url, name, large) {
        const initial = (name || '?').trim().charAt(0).toUpperCase() || '?';
        const letter = () => {
            const span = document.createElement('span');
            span.className = 'chat-avatar chat-avatar-letter' + (large ? ' lg' : '');
            span.textContent = initial;
            return span;
        };
        if (!url) return letter();
        const img = document.createElement('img');
        img.className = 'chat-avatar' + (large ? ' lg' : '');
        img.alt = initial;
        img.src = url;
        img.onerror = () => img.replaceWith(letter());
        return img;
    }

    function formatSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function formatTime(ts) {
        const d = ts && ts.toDate ? ts.toDate() : new Date();
        return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }

    function fallbackName(chatId, role) {
        const num = String(chatId || '').split('_')[1] || chatId;
        return (role === 'seller' ? 'Seller #' : 'User #') + num;
    }

    function safeFileName(name) {
        return name.replace(/[^a-zA-Z0-9._-]/g, '_').slice(0, 120);
    }

    // ---------- Firebase sign-in (once per page) ----------

    function ensureFirebase() {
        if (fbPromise) return fbPromise;
        fbPromise = (async () => {
            const res = await fetch(TOKEN_URL, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('Chat token request failed (' + res.status + ')');
            const data = await res.json();
            const c = data.config || {};
            if (!c.apiKey || !c.projectId || !c.appId) {
                throw new Error('Firebase web settings are empty. Fill them in Settings > Authentication.');
            }
            const app = getApps().some(a => a.name === 'web-chat')
                ? getApp('web-chat')
                : initializeApp(c, 'web-chat');
            const auth = getAuth(app);
            const cred = await signInWithCustomToken(auth, data.token);
            fb = {
                db: getFirestore(app),
                storage: getStorage(app),
                uid: cred.user.uid,
                chatId: data.chatId || null,
            };
            return fb;
        })();
        fbPromise.catch(() => { fbPromise = null; });
        return fbPromise;
    }

    // ---------- rendering ----------

    function fileNode(f) {
        if (f.type && f.type.startsWith('image/')) {
            const a = document.createElement('a');
            a.href = f.url;
            a.target = '_blank';
            a.rel = 'noopener';
            const img = document.createElement('img');
            img.src = f.url;
            img.alt = f.name;
            a.appendChild(img);
            return a;
        }
        const a = document.createElement('a');
        a.href = f.url;
        a.target = '_blank';
        a.rel = 'noopener';
        a.className = 'chat-file';
        a.innerHTML = '<i class="ti ti-file-text fs-3"></i><span></span>';
        a.querySelector('span').textContent = f.name + ' (' + formatSize(f.size || 0) + ')';
        return a;
    }

    function messageRow(m) {
        const mine = m.senderRole === MY_ROLE;
        const row = document.createElement('div');
        row.className = 'chat-row ' + (mine ? 'me' : 'them');

        if (!mine) row.appendChild(avatarNode(current && current.avatar, current ? current.name : ''));

        const stack = document.createElement('div');
        stack.className = 'chat-stack';

        const bubble = document.createElement('div');
        bubble.className = 'chat-bubble' + (m.text ? ' has-text' : '');
        if (m.text) {
            const t = document.createElement('div');
            t.textContent = m.text;
            bubble.appendChild(t);
        }
        if (m.attachments && m.attachments.length) {
            const list = document.createElement('div');
            list.className = 'chat-attachments';
            m.attachments.forEach(f => list.appendChild(fileNode(f)));
            bubble.appendChild(list);
        }

        const time = document.createElement('div');
        time.className = 'chat-time';
        time.textContent = formatTime(m.createdAt);

        stack.appendChild(bubble);
        stack.appendChild(time);
        row.appendChild(stack);

        if (mine) row.appendChild(avatarNode(ME.avatar, ME.name));
        return row;
    }

    function renderMessages(opts) {
        opts = opts || {};
        const nearBottom = messagesEl.scrollHeight - messagesEl.scrollTop - messagesEl.clientHeight < 80;
        messagesEl.innerHTML = '';
        if (messages.length) {
            const day = document.createElement('div');
            day.className = 'chat-day';
            day.textContent = 'Today';
            messagesEl.appendChild(day);
        }
        messages.forEach(m => messagesEl.appendChild(messageRow(m)));
        if (opts.forceBottom || nearBottom) messagesEl.scrollTop = messagesEl.scrollHeight;
    }

    function renderPreview() {
        previewEl.innerHTML = '';
        pending.forEach((p, idx) => {
            const box = document.createElement('div');
            box.className = 'chat-preview';
            if (p.isImage) {
                const img = document.createElement('img');
                img.src = p.url;
                box.appendChild(img);
            } else {
                box.innerHTML = '<i class="ti ti-file-text fs-2 d-block"></i>';
            }
            const name = document.createElement('div');
            name.className = 'name';
            name.textContent = p.name;
            box.appendChild(name);

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'remove';
            rm.setAttribute('aria-label', 'Remove file');
            rm.innerHTML = '&times;';
            rm.addEventListener('click', () => {
                URL.revokeObjectURL(p.url);
                pending.splice(idx, 1);
                renderPreview();
            });
            box.appendChild(rm);
            previewEl.appendChild(box);
        });
        infoEl.textContent = pending.length + ' / ' + MAX_FILES + ' files selected';
        infoEl.className = 'chat-limit' + (pending.length >= MAX_FILES ? ' full' : '');
    }

    function clearPending() {
        pending.forEach(p => URL.revokeObjectURL(p.url));
        pending = [];
        renderPreview();
    }

    // ---------- chat data ----------

    function messageMillis(snap) {
        const t = snap.data().createdAt;
        return t && t.toMillis ? t.toMillis() : Number.MAX_SAFE_INTEGER; // unsent/pending writes go last
    }

    function rebuildMessages() {
        messages = Array.from(msgMap.values())
            .sort((a, b) => messageMillis(a) - messageMillis(b))
            .map(d => d.data());
    }

    function oldestSnapshot() {
        let oldest = null;
        msgMap.forEach(snap => {
            if (!oldest || messageMillis(snap) < messageMillis(oldest)) oldest = snap;
        });
        return oldest;
    }

    // Live listener on the newest PAGE messages only.
    function subscribe(chatId) {
        if (unsubscribe) unsubscribe();
        const mySession = ++session;
        msgMap = new Map();
        msgCollection = collection(fb.db, 'chats', chatId, 'messages');
        hasOlder = true;
        loadingOlder = false;
        firstSnapshot = true;
        messages = [];
        renderMessages({ forceBottom: true });

        const q = query(msgCollection, orderBy('createdAt', 'desc'), limit(PAGE));
        unsubscribe = onSnapshot(q, snap => {
            if (mySession !== session) return;
            snap.docChanges().forEach(ch => {
                if (ch.type !== 'removed') msgMap.set(ch.doc.id, ch.doc);
            });
            if (firstSnapshot) {
                hasOlder = snap.size === PAGE;
                firstSnapshot = false;
            }
            rebuildMessages();
            renderMessages();
        }, err => showStatus('Chat error: ' + err.message));
    }

    // Loads the next PAGE older messages when the user scrolls to the top.
    async function loadOlder() {
        if (!hasOlder || loadingOlder || !msgCollection) return;
        const oldest = oldestSnapshot();
        if (!oldest) return;
        const mySession = session;
        loadingOlder = true;
        const previousHeight = messagesEl.scrollHeight;
        try {
            const snap = await getDocs(query(msgCollection, orderBy('createdAt', 'desc'), startAfter(oldest), limit(PAGE)));
            if (mySession !== session) return;
            snap.docs.forEach(d => msgMap.set(d.id, d));
            hasOlder = snap.size === PAGE;
            rebuildMessages();
            loadingOlder = false;
            renderMessages();
            // Keep the reader's position: new content was added above.
            messagesEl.scrollTop = messagesEl.scrollHeight - previousHeight;
        } catch (e) {
            if (mySession === session) {
                loadingOlder = false;
                renderMessages();
            }
            showStatus('Could not load older messages: ' + e.message);
        } finally {
            if (mySession === session) loadingOlder = false;
        }
    }

    messagesEl.addEventListener('scroll', () => {
        if (messagesEl.scrollTop < 80) loadOlder();
    });

    async function send() {
        if (sending || !current) return;
        const text = inputEl.value.trim();
        if (!text && !pending.length) return;

        sending = true;
        sendBtn.disabled = true;
        showStatus('');
        try {
            await ensureFirebase();
            const chatId = SOLO ? fb.chatId : current.chatId;

            const attachments = [];
            for (const p of pending) {
                const path = 'chats/' + chatId + '/' + Date.now() + '_' + Math.random().toString(36).slice(2, 8) + '_' + safeFileName(p.name);
                const fileRef = ref(fb.storage, path);
                await uploadBytes(fileRef, p.file, { contentType: p.file.type || undefined });
                attachments.push({
                    name: p.name,
                    size: p.size,
                    type: p.file.type || '',
                    url: await getDownloadURL(fileRef),
                    path: path,
                });
            }

            const chatRef = doc(fb.db, 'chats', chatId);
            await addDoc(collection(chatRef, 'messages'), {
                text: text,
                attachments: attachments,
                senderId: fb.uid,
                senderRole: MY_ROLE,
                createdAt: serverTimestamp(),
            });

            const meta = {
                // Participant type, so the admin list can show Seller / User.
                role: SOLO ? 'seller' : current.type,
                lastMessage: text || ('📎 ' + attachments.length + (attachments.length > 1 ? ' files' : ' file')),
                lastMessageAt: serverTimestamp(),
            };
            // Only admin sets the display name (seller side does not know it).
            if (MY_ROLE === 'admin') {
                meta.name = current.name;
                if (current.avatar) meta.avatar = current.avatar;
            }
            await setDoc(chatRef, meta, { merge: true });

            inputEl.value = '';
            clearPending();
        } catch (e) {
            showStatus('Message not sent: ' + e.message);
        } finally {
            sending = false;
            sendBtn.disabled = false;
        }
    }

    // ---------- inbox (admin): list of all chats ----------

    function renderList() {
        const term = (inboxSearchEl.value || '').trim().toLowerCase();
        const rows = chatList.filter(c => {
            if (!term) return true;
            const name = (c.name || fallbackName(c.id, c.role)).toLowerCase();
            return name.includes(term) || (c.lastMessage || '').toLowerCase().includes(term);
        });

        inboxItemsEl.innerHTML = '';
        if (!rows.length) {
            const empty = document.createElement('div');
            empty.className = 'inbox-empty';
            empty.textContent = chatList.length ? 'No chats match your search.' : 'No chats yet.';
            inboxItemsEl.appendChild(empty);
            return;
        }

        rows.forEach(c => {
            const name = c.name || fallbackName(c.id, c.role);
            const item = document.createElement('div');
            item.className = 'inbox-item' + (c.id === activeChatId ? ' active' : '');
            item.appendChild(avatarNode(c.avatar || null, name));

            const meta = document.createElement('div');
            meta.className = 'meta';

            const top = document.createElement('div');
            top.className = 'top';
            const nm = document.createElement('div');
            nm.className = 'nm';
            nm.textContent = name;
            const tm = document.createElement('div');
            tm.className = 'tm';
            tm.textContent = c.lastMessageAt ? formatTime(c.lastMessageAt) : '';
            top.appendChild(nm);
            top.appendChild(tm);

            const lm = document.createElement('div');
            lm.className = 'lm';
            lm.textContent = c.lastMessage || '';

            const tag = document.createElement('span');
            tag.className = 'inbox-tag';
            tag.textContent = c.role === 'seller' ? 'Seller' : 'User';
            nm.appendChild(tag);

            meta.appendChild(top);
            meta.appendChild(lm);
            item.appendChild(meta);

            item.addEventListener('click', () => selectChat(c));
            inboxItemsEl.appendChild(item);
        });
    }

    function subscribeList() {
        const q = query(collection(fb.db, 'chats'), orderBy('lastMessageAt', 'desc'));
        onSnapshot(q, snap => {
            chatList = snap.docs.map(d => ({ id: d.id, ...d.data() }));
            renderList();
        }, err => showStatus('Chat list error: ' + err.message));
    }

    function selectChat(c) {
        activeChatId = c.id;
        const name = c.name || fallbackName(c.id, c.role);
        current = {
            chatId: c.id,
            name: name,
            avatar: c.avatar || null,
            type: c.role === 'seller' ? 'seller' : 'user',
        };
        headerAvatarEl.innerHTML = '';
        headerAvatarEl.appendChild(avatarNode(current.avatar, name, true));
        nameEl.textContent = name;
        typeEl.textContent = c.role === 'seller' ? 'Seller' : 'User';
        inputEl.disabled = false;
        sendBtn.disabled = false;
        inputEl.value = '';
        clearPending();
        showStatus('');
        renderList();
        subscribe(c.id);
        setTimeout(() => inputEl.focus(), 0);
    }

    function resetInboxHeader() {
        headerAvatarEl.innerHTML = '';
        nameEl.textContent = 'Select a chat';
        typeEl.textContent = '';
        inputEl.disabled = true;
        sendBtn.disabled = true;
        messages = [];
        renderMessages();
    }

    // ---------- panel open / close ----------

    function openPanel() {
        backdropEl && backdropEl.classList.add('open');
        panelEl().classList.add('open');
        setTimeout(() => inputEl.focus(), 300);
    }

    function closePanel() {
        backdropEl && backdropEl.classList.remove('open');
        panelEl().classList.remove('open');
    }

    function panelEl() { return panel; }

    async function openChat(btn) {
        const type = btn.dataset.chatType;
        const id = btn.dataset.chatId;
        const name = btn.dataset.chatName || ('#' + id);

        current = {
            chatId: type + '_' + id,
            name: name,
            avatar: btn.dataset.chatAvatar || null,
            type: type,
        };
        headerAvatarEl.innerHTML = '';
        headerAvatarEl.appendChild(avatarNode(current.avatar, name, true));
        nameEl.textContent = name;
        typeEl.textContent = type === 'seller' ? 'Seller' : 'User';
        inputEl.value = '';
        clearPending();
        showStatus('');
        openPanel();

        try {
            await ensureFirebase();
            subscribe(current.chatId);
        } catch (e) {
            showStatus('Could not connect: ' + e.message);
        }
    }

    // ---------- events ----------

    // Icon click, or click anywhere on a chat table row, opens the chat (admin only).
    document.addEventListener('click', e => {
        let btn = e.target.closest('.chat-open');
        if (!btn) {
            const row = e.target.closest('#user-chat-table tbody tr, #seller-chat-table tbody tr');
            btn = row ? row.querySelector('.chat-open') : null;
        }
        if (btn) openChat(btn);
    });

    if (INBOX) {
        resetInboxHeader();
        inboxSearchEl.addEventListener('input', renderList);
        ensureFirebase()
            .then(() => subscribeList())
            .catch(e => showStatus('Could not connect: ' + e.message));
    } else if (!SOLO) {
        closeEl.addEventListener('click', closePanel);
        backdropEl.addEventListener('click', closePanel);
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && panel.classList.contains('open')) closePanel();
        });
    } else {
        // Seller page: the single conversation with Admin opens straight away.
        current = { chatId: null, name: 'Admin', avatar: null, type: 'seller' };
        headerAvatarEl.innerHTML = '';
        headerAvatarEl.appendChild(avatarNode(null, 'Admin', true));
        nameEl.textContent = 'Admin';
        typeEl.textContent = 'Support';
        renderPreview();
        ensureFirebase()
            .then(() => subscribe(fb.chatId))
            .catch(e => showStatus('Could not connect: ' + e.message));
    }

    attachBtn.addEventListener('click', () => fileEl.click());

    fileEl.addEventListener('change', () => {
        const chosen = Array.from(fileEl.files);
        const room = MAX_FILES - pending.length;
        if (chosen.length > room) {
            showStatus('You can attach up to ' + MAX_FILES + ' files per message.');
        }
        chosen.slice(0, Math.max(room, 0)).forEach(file => {
            if (!ALLOWED.test(file.type || '') || file.size > MAX_BYTES) {
                showStatus('"' + file.name + '" is not allowed (images or documents up to 10 MB).');
                return;
            }
            pending.push({
                file: file,
                name: file.name,
                size: file.size,
                isImage: file.type.indexOf('image/') === 0,
                url: URL.createObjectURL(file),
            });
        });
        fileEl.value = '';
        renderPreview();
    });

    formEl.addEventListener('submit', e => {
        e.preventDefault();
        send();
    });
}
