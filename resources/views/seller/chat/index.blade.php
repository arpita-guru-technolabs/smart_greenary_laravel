@extends('layouts.seller.app', ['page' => $menuSeller['chat']['active'] ?? ""])

@section('title', __('labels.chat'))

@section('header_data')
    @php
        $page_title = __('labels.chat');
        $page_pretitle = __('labels.list');
    @endphp
@endsection

@section('seller-content')
    <style>
        /* Stop the page from stretching to full screen height, which left an empty band above the footer */
        .page-wrapper:has(.chat-page) { min-height: 0 !important; flex-grow: 0 !important; }
        .page-body:has(.chat-page) { flex: 0 0 auto !important; min-height: 0 !important; padding-bottom: 0; }
        .chat-page { margin: 0; }
        /* Taller chat: fill the screen below the top bar */
        .chat-page .chat-panel.inline { height: calc(100vh - 190px); min-height: 560px; }
    </style>
    <div class="chat-page">
        @include('admin.chat._chat-modal', ['solo' => true])
    </div>
@endsection
