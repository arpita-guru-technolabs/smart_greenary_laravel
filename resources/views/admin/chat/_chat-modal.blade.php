@php
    // $solo = true: full-page chat with one contact (used by the seller panel, which only chats with Admin).
    $solo = $solo ?? false;
    // $inbox = true: right-hand pane of the admin "Chats" inbox (admin side, list on the left).
    $inbox = $inbox ?? false;
    if ($inbox) { $solo = false; }
    $inline = $solo || $inbox;
    $meAvatar = auth()->user()->profile_image ?? null;
    $meName = auth()->user()->name ?? 'Me';
@endphp

<style>
    #user-chat-table tbody tr, #seller-chat-table tbody tr { cursor: pointer; }
    #user-chat-table tbody tr:hover, #seller-chat-table tbody tr:hover { background: rgba(0, 0, 0, .03); }

    /* Circular avatar: image, or first letter when there is no image */
    .chat-avatar {
        width: 36px; height: 36px; border-radius: 50%; object-fit: cover; flex-shrink: 0;
        display: inline-flex; align-items: center; justify-content: center;
    }
    .chat-avatar-letter {
        background: var(--tblr-primary-lt, #e6f4ea); color: var(--tblr-primary, #206bc4);
        font-weight: 600; font-size: .95rem; text-transform: uppercase;
    }
    .chat-avatar.lg { width: 44px; height: 44px; font-size: 1.1rem; }

    /* Right-side chat panel */
    .chat-backdrop {
        position: fixed; inset: 0; background: rgba(15, 23, 42, .35); z-index: 1055;
        opacity: 0; visibility: hidden; transition: opacity .25s ease, visibility .25s ease;
    }
    .chat-backdrop.open { opacity: 1; visibility: visible; }
    .chat-panel {
        position: fixed; top: 0; right: 0; height: 100vh; width: 440px; max-width: 100vw;
        background: #fff; z-index: 1060; display: flex; flex-direction: column;
        box-shadow: -12px 0 32px rgba(15, 23, 42, .18);
        transform: translateX(100%); transition: transform .28s ease;
    }
    .chat-panel.open { transform: translateX(0); }
    .chat-panel.inline {
        position: relative; top: auto; right: auto; height: calc(100vh - 230px); min-height: 480px;
        width: 100%; max-width: none; transform: none; box-shadow: 0 1px 3px rgba(16, 24, 40, .08);
        border: 1px solid #e6e8ec; border-radius: 12px; overflow: hidden;
    }

    .chat-header {
        display: flex; align-items: center; gap: 12px; padding: 16px 20px;
        border-bottom: 1px solid #e6e8ec;
    }
    .chat-header .chat-title { font-weight: 600; font-size: 1rem; line-height: 1.2; }
    .chat-header .chat-subtitle {
        display: inline-block; margin-top: 4px; padding: 1px 8px; border-radius: 999px;
        font-size: .72rem; background: #f1f3f5; color: #667085;
    }
    .chat-close {
        margin-left: auto; width: 36px; height: 36px; border-radius: 50%; border: 0;
        background: #f1f3f5; color: #475467; display: inline-flex; align-items: center;
        justify-content: center; cursor: pointer; flex-shrink: 0;
    }
    .chat-close:hover { background: #e4e7ec; color: #101828; }

    .chat-body {
        flex: 1; overflow-y: auto; padding: 20px; background: #f4f6fa;
        display: flex; flex-direction: column; gap: 14px;
    }
    .chat-day {
        align-self: center; font-size: .75rem; color: #667085; background: #e4e7ec;
        padding: 3px 12px; border-radius: 999px;
    }
    .chat-row { display: flex; align-items: flex-end; gap: 8px; }
    .chat-row.me { justify-content: flex-end; }
    .chat-stack { max-width: 72%; display: flex; flex-direction: column; }
    .chat-row.me .chat-stack { align-items: flex-end; }
    .chat-bubble {
        padding: 10px 14px; border-radius: 16px; font-size: .92rem; line-height: 1.45;
        box-shadow: 0 1px 2px rgba(16, 24, 40, .06); word-break: break-word;
    }
    .chat-row.them .chat-bubble { background: #fff; color: #101828; border-bottom-left-radius: 4px; }
    .chat-row.me .chat-bubble { background: var(--tblr-primary, #206bc4); color: #fff; border-bottom-right-radius: 4px; }
    .chat-time { font-size: .7rem; color: #98a2b3; margin-top: 4px; padding: 0 4px; }

    .chat-attachments { display: flex; flex-direction: column; gap: 6px; }
    .chat-bubble.has-text .chat-attachments { margin-top: 8px; }
    .chat-attachments img { max-width: 200px; max-height: 150px; border-radius: 10px; object-fit: cover; display: block; }
    .chat-file {
        display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 10px;
        background: #f9fafb; border: 1px solid #e4e7ec; color: #101828; text-decoration: none; font-size: .85rem;
    }
    .chat-file:hover { background: #f2f4f7; color: #101828; }

    .chat-footer { border-top: 1px solid #e6e8ec; padding: 14px 16px; background: #fff; }
    .chat-previews { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 8px; }
    .chat-preview {
        position: relative; width: 72px; border: 1px solid #e4e7ec; border-radius: 10px;
        padding: 4px; text-align: center; font-size: .7rem; color: #344054; background: #fff;
    }
    .chat-preview img { width: 60px; height: 50px; object-fit: cover; border-radius: 6px; display: block; margin: 0 auto; }
    .chat-preview .name { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .chat-preview .remove {
        position: absolute; top: -6px; right: -6px; width: 20px; height: 20px; border-radius: 50%;
        border: 0; background: #d92d20; color: #fff; font-size: 12px; line-height: 1; cursor: pointer;
    }
    .chat-limit { font-size: .75rem; color: #98a2b3; margin-bottom: 8px; }
    .chat-limit.full { color: #d92d20; }
    .chat-form { display: flex; align-items: center; gap: 8px; }
    .chat-input {
        flex: 1; height: 42px; border-radius: 999px; border: 1px solid #d0d5dd; padding: 0 16px;
        font-size: .92rem; outline: none;
    }
    .chat-input:focus { border-color: var(--tblr-primary, #206bc4); box-shadow: 0 0 0 3px rgba(32, 107, 196, .12); }
    .chat-icon-btn {
        width: 42px; height: 42px; border-radius: 50%; border: 1px solid #d0d5dd; background: #fff;
        color: #475467; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; flex-shrink: 0;
    }
    .chat-icon-btn:hover { background: #f9fafb; }
    .chat-send {
        width: 42px; height: 42px; border-radius: 50%; border: 0; flex-shrink: 0; cursor: pointer;
        background: var(--tblr-primary, #206bc4); color: #fff; display: inline-flex; align-items: center; justify-content: center;
    }
    .chat-send:hover { filter: brightness(.95); }

    @media (max-width: 575.98px) {
        .chat-panel { width: 100vw; }
    }
</style>

@unless($inline)
<div class="chat-backdrop" id="chatBackdrop"></div>
@endunless

<aside class="chat-panel{{ $inline ? ' inline' : '' }}" id="chatPanel" role="dialog" aria-modal="true" aria-labelledby="chatModalName"
       data-solo="{{ $solo ? '1' : '0' }}"
       data-inbox="{{ $inbox ? '1' : '0' }}"
       data-my-role="{{ $solo ? 'seller' : 'admin' }}"
       data-token-url="{{ $solo ? route('seller.chat.token') : route('admin.chat.token') }}"
       data-me-name="{{ $meName }}"
       data-me-avatar="{{ $meAvatar }}">
    <div class="chat-header">
        <span id="chatHeaderAvatar"></span>
        <div style="min-width: 0;">
            <div class="chat-title text-truncate" id="chatModalName">Chat</div>
            <span class="chat-subtitle" id="chatModalType"></span>
        </div>
        @unless($inline)
        <button type="button" class="chat-close" id="chatClose" aria-label="Close chat" title="Close">
            <i class="ti ti-x fs-3"></i>
        </button>
        @endunless
    </div>

    <div class="chat-body" id="chatMessages"></div>

    <div class="chat-footer">
        <div class="alert alert-danger py-2 px-3 small mb-2" id="chatStatus" style="display: none;"></div>
        <div class="chat-previews" id="chatPreview"></div>
        <div class="chat-limit" id="chatAttachInfo">0 / 5 files selected</div>
        <form id="chatForm" class="chat-form">
            <input type="file" id="chatFiles" class="d-none" multiple
                   accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.csv,.txt">
            <button type="button" class="chat-icon-btn" id="chatAttachBtn" title="Attach files (up to 5)">
                <i class="ti ti-paperclip fs-3"></i>
            </button>
            <input type="text" id="chatInput" class="chat-input" placeholder="Type a message..." autocomplete="off">
            <button type="submit" class="chat-send" title="Send">
                <i class="ti ti-send fs-3"></i>
            </button>
        </form>
    </div>
</aside>

@push('scripts')
    <script type="module" src="{{ asset('assets/js/web-chat.js') }}"></script>
@endpush
