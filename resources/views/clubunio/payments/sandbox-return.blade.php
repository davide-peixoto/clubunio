<!doctype html>
<html lang="{{ $locale }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><title>{{ trans('payment_sandbox.return_title', [], $locale) }}</title>
<style>body{margin:0;background:#f2f6fb;color:#163653;font:16px/1.6 system-ui,sans-serif}main{max-width:32rem;margin:10vh auto;padding:2rem;background:white;border:1px solid #dce6f1;border-radius:1rem}a{display:inline-flex;align-items:center;min-height:48px;box-sizing:border-box;padding:.8rem 1.2rem;background:linear-gradient(125deg,#164b8a,#2065a7);color:white;border:1px solid #164b8a;border-radius:10px;text-decoration:none}a:focus-visible{outline:3px solid #48a9e8;outline-offset:3px}small{display:block;margin-top:1.5rem}</style></head>
<body><main><h1>{{ trans('payment_sandbox.return_title', [], $locale) }}</h1><p>{{ trans('payment_sandbox.return_message', [], $locale) }}</p>
@if($appLink)<a href="{{ $appLink }}">{{ trans('payment_sandbox.open_app', [], $locale) }}</a>@endif
<small>{{ trans('payment_sandbox.notice', [], $locale) }}</small></main></body></html>
