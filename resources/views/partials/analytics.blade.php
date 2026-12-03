{{--
    Analytics for amsazsweets.pk, included just before </head>.
    - Google Analytics 4: property "amsazsweets.pk" (account Aiwapk), enhanced measurement on.
    - Microsoft Clarity: project "amsazsweets.pk".
    Printed only on the live domain, so local and staging copies send nothing.
    Set an ID to '' to switch that tool off.
--}}
@php
    $gaId = 'G-DPSP8YQYTX';
    $clarityId = 'zn7dg750og';
    $isLiveHost = in_array(strtolower(request()->getHost()), ['amsazsweets.pk', 'www.amsazsweets.pk'], true);
@endphp
@if ($isLiveHost && $gaId !== '')
<!-- Google Analytics 4 -->
<script async src="https://www.googletagmanager.com/gtag/js?id={{ $gaId }}"></script>
<script>window.dataLayer = window.dataLayer || []; function gtag(){dataLayer.push(arguments);} gtag('js', new Date()); gtag('config', '{{ $gaId }}');</script>
<!-- GA4 lead events: WhatsApp, email and phone link clicks -->
<script>document.addEventListener('click',function(e){var a=e.target&&e.target.closest?e.target.closest('a[href]'):null;if(!a||typeof window.gtag!=='function'){return;}var h=a.getAttribute('href')||'',p={page_path:window.location.pathname};if(/wa\.me|api\.whatsapp\.com|whatsapp:/i.test(h)){gtag('event','whatsapp_click',p);}else if(h.indexOf('mailto:')===0){gtag('event','email_click',p);}else if(h.indexOf('tel:')===0){gtag('event','phone_click',p);}},true);</script>
@endif
@if ($isLiveHost && $clarityId !== '')
<!-- Microsoft Clarity: loaded after the first scroll, tap or key press, or 5 s after load, so it never delays the first paint -->
<script>(function(){var done=false;function load(){if(done){return;}done=true;(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","{{ $clarityId }}");}['scroll','pointerdown','keydown','touchstart'].forEach(function(n){window.addEventListener(n,load,{once:true,passive:true});});window.addEventListener('load',function(){setTimeout(load,5000);});})();</script>
@endif
