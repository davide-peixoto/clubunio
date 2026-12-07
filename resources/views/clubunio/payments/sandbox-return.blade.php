<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>{{ trans('payment_sandbox.return_title', [], $locale) }}</title>
<style>body{margin:0;background:#f4f7fb;color:#182238;font:16px/1.6 system-ui,sans-serif}main{max-width:32rem;margin:10vh auto;padding:2rem;background:white;border-radius:1rem}a{display:inline-block;padding:.8rem 1.2rem;background:#176b53;color:white;border-radius:.6rem;text-decoration:none}small{display:block;margin-top:1.5rem}</style></head>
<body><main><h1>{{ trans('payment_sandbox.return_title', [], $locale) }}</h1><p>{{ trans('payment_sandbox.return_message', [], $locale) }}</p>
@if($appLink)<a href="{{ $appLink }}">{{ trans('payment_sandbox.open_app', [], $locale) }}</a>@endif
<small>{{ trans('payment_sandbox.notice', [], $locale) }}</small></main></body></html>
