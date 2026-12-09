@extends('layouts.admin.app', ['page' => $menuAdmin['chat']['active'] ?? "", 'sub_page' => $menuAdmin['chat']['route']['all_chats']['sub_active'] ?? null])

@section('title', __('labels.chats'))

@section('header_data')
    @php
        $page_title = __('labels.chats');
        $page_pretitle = __('labels.chat');
    @endphp
@endsection


@section('admin-content')
<style>
    .chat-inbox {
        display: flex; height: calc(100vh - 190px); min-height: 560px;
        border: 1px solid #e6e8ec; border-radius: 12px; overflow: hidden; background: #fff;
    }
    .chat-inbox .chat-panel.inline { height: 100%; border: 0; border-radius: 0; flex: 1; min-width: 0; }

    .inbox-list { width: 340px; flex-shrink: 0; border-right: 1px solid #e6e8ec; display: flex; flex-direction: column; }
    .inbox-search { padding: 14px; border-bottom: 1px solid #e6e8ec; }
    .inbox-search input {
        width: 100%; height: 38px; border-radius: 999px; border: 1px solid #d0d5dd; padding: 0 14px; font-size: .9rem; outline: none;
    }
    .inbox-search input:focus { border-color: var(--tblr-primary, #206bc4); }
    .inbox-items { flex: 1; overflow-y: auto; }
    .inbox-item {
        display: flex; gap: 12px; padding: 12px 14px; border-bottom: 1px solid #f2f4f7; cursor: pointer; align-items: center;
    }
    .inbox-item:hover { background: #f9fafb; }
    .inbox-item.active { background: #eef4ff; }
    .inbox-item .meta { min-width: 0; flex: 1; }
    .inbox-item .top { display: flex; justify-content: space-between; gap: 8px; align-items: center; }
    .inbox-item .nm { font-weight: 600; font-size: .92rem; color: #101828; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .inbox-item .tm { font-size: .7rem; color: #98a2b3; white-space: nowrap; }
    .inbox-item .lm { font-size: .8rem; color: #667085; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
    .inbox-tag {
        display: inline-block; font-size: .65rem; padding: 0 6px; border-radius: 999px; background: #f1f3f5; color: #667085; margin-left: 6px; vertical-align: middle;
    }
    .inbox-empty { padding: 24px; text-align: center; color: #98a2b3; font-size: .9rem; }
    @media (max-width: 767.98px) {
        .chat-inbox { flex-direction: column; height: auto; min-height: 0; }
        .inbox-list { width: 100%; max-height: 260px; border-right: 0; border-bottom: 1px solid #e6e8ec; }
        .chat-inbox .chat-panel.inline { min-height: 420px; }
    }
</style>
    <div class="chat-inbox">
        <div class="inbox-list">
            <div class="inbox-search">
                <input type="text" id="inboxSearch" placeholder="Search chats..." autocomplete="off">
            </div>
            <div class="inbox-items" id="inboxItems">
                <div class="inbox-empty">Loading chats...</div>
            </div>
        </div>

        @include('admin.chat._chat-modal', ['inbox' => true])
    </div>
@endsection
