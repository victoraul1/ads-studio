@props(['title'=>'Dashboard'])
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>{{ $title }} · Victor Galindo Ads</title>@vite(['resources/css/app.css','resources/js/app.js'])</head>
<body><a class="skip-link" href="#main">Skip to content</a>
@auth
<div class="app-shell"><aside class="sidebar"><a class="brand" href="{{ route('dashboard') }}"><span class="brand-mark">VG<span>↗</span></span><span>VICTOR GALINDO<small>ADS STUDIO</small></span></a><div class="nav-caption">WORKSPACE</div><nav aria-label="Main navigation">
@foreach(['dashboard'=>['◫','Overview'],'studio.index'=>['✦','Create an ad'],'projects.index'=>['▤','Projects'],'workflows'=>['◇','Workflows'],'usage'=>['↗','Usage']] as $route=>$item)
<a class="nav-link {{ request()->routeIs($route==='projects.index'?'projects.*':$route)?'active':'' }}" href="{{ route($route) }}"><span aria-hidden="true">{{ $item[0] }}</span>{{ $item[1] }}@if($route==='workflows')<span class="nav-dot"></span>@endif</a>
@endforeach
@if(auth()->user()->is_admin)<a class="nav-link {{ request()->routeIs('settings')?'active':'' }}" href="{{ route('settings') }}"><span aria-hidden="true">⚙</span>Settings</a>@endif
</nav><div class="mobile-account"><a href="{{ route('password.edit') }}">Account security</a><form method="post" action="{{ route('logout') }}">@csrf<button type="submit">Sign out ↗</button></form></div><div class="sidebar-bottom"><div class="workspace-note"><span class="tiny-dot"></span> Your private creative workspace</div><div class="account"><span class="avatar">VG</span><div><strong>{{ auth()->user()->name }}</strong><a href="{{ route('password.edit') }}">Account security</a></div></div><form method="post" action="{{ route('logout') }}">@csrf<button class="sign-out" type="submit">Sign out ↗</button></form></div></aside>
<div class="main-shell"><header class="topbar"><div><span class="muted">Workspace</span><span class="slash">/</span>{{ $title }}</div><span class="status-pill"><span class="tiny-dot"></span> {{ config('ads.generation_enabled')?'Workspace ready':'Setup required' }}</span></header><main id="main">
@if(session('success'))<div class="notice success" role="status">{{ session('success') }}</div>@endif
@if($errors->any())<div class="notice error" role="alert"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
{{ $slot }}</main><footer><span>VICTOR GALINDO ADS</span><span>From a clear brief to a considered prompt.</span></footer></div></div>
@else
<main class="auth-main" id="main"><a class="brand" href="/login"><span class="brand-mark">VG<span>↗</span></span><span>VICTOR GALINDO<small>ADS STUDIO</small></span></a>{{ $slot }}</main>
@endauth
</body></html>
