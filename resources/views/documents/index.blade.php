{{-- Document browser with role-based visibility, upload & folder management | ClubCEP.eu --}}
<x-layout :title="__('Documents')">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0">@icon('📁') {{ __('Documents') }}</h4>
        @if($canManage)
            <button class="btn btn-primary btn-sm" data-bs-toggle="collapse" aria-expanded="false" data-bs-target="#uploadPanel">
                @icon('⬆') {{ __('Upload') }}
            </button>
        @endif
    </div>

    {{-- Search --}}
    <form method="GET" action="{{ route('documents.index') }}" class="mb-3 d-flex gap-2" style="max-width:400px">
        <input type="text" name="search" class="form-control form-control-sm" placeholder="{{ __('Search documents…') }}" value="{{ $search ?? '' }}">
        <button class="btn btn-sm btn-outline-primary">{{ __('Search') }}</button>
        @if($search ?? false)
            <a href="{{ route('documents.index') }}" class="btn btn-sm btn-outline-secondary">✕</a>
        @endif
    </form>

    @if($search ?? false)
        <div class="alert alert-info py-2 mb-3">{{ __('Results for') }} "<strong>{{ $search }}</strong>" — {{ $files->count() }} {{ __('found') }}</div>
    @endif

    {{-- Upload panel (instructors/bureau) --}}
    @if($canManage)
        <div class="collapse mb-3" id="uploadPanel">
            <div class="card dc-card">
                <div class="card-body">
                    <form method="POST" action="{{ route('documents.upload') }}" enctype="multipart/form-data">
                        @csrf
                        <input type="hidden" name="folder" value="{{ $folder }}">
                        <div class="row g-2 align-items-end">
                            <div class="col-md-4">
                                <label class="form-label small">{{ __('Files') }}</label>
                                <input type="file" name="files[]" class="form-control form-control-sm" multiple required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">{{ __('Description') }}</label>
                                <input type="text" name="description" class="form-control form-control-sm" placeholder="{{ __('Optional') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small">{{ __('Visible to') }}</label>
                                <select name="visibility" class="form-select form-select-sm">
                                    @foreach(\App\Models\LibraryFile::visibilityMeta() as $v => $meta)
                                        <option value="{{ $v }}" {{ $v === 'members' ? 'selected' : '' }}>@icon($meta['icon']) {{ $meta['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button class="btn btn-primary btn-sm w-100">{{ __('Upload') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <div class="row">
        {{-- Folder sidebar --}}
        <div class="col-md-3">
            <div class="card dc-card mb-3">
                <div class="card-header py-2">{{ __('Folders') }}</div>
                <div style="max-height:500px;overflow-y:auto">
                    <a href="{{ route('documents.index', ['folder' => '/']) }}" class="list-group-item list-group-item-action doc-tree-link py-1 border-0 d-flex align-items-center {{ $folder === '/' ? 'active' : '' }}">
                        <span class="doc-tree-spacer"></span>
                        <span class="doc-tree-icon">📁</span> {{ __('Root') }}
                        @foreach($folderTiers['/'] ?? [] as $tier)
                            @php $meta = \App\Models\LibraryFile::visibilityMeta()[$tier]; @endphp
                            {{-- Bare icon, not @icon(): this badge has no text fallback, so
                                 gating it behind the decorative-icon preference would leave an
                                 empty colored pill for anyone with icons turned off. --}}
                            <span class="badge doc-vis-pill bg-{{ $meta['color'] }}-subtle text-{{ $meta['color'] }}-emphasis border border-{{ $meta['color'] }}-subtle ms-1" title="{{ __('Contains :tier-visible files', ['tier' => $meta['label']]) }}">{{ $meta['icon'] }}</span>
                        @endforeach
                    </a>
                    @foreach($folders as $f)
                        @if($f !== '/')
                        @php
                            $depth = substr_count(trim($f, '/'), '/');
                            $isActive = $folder === $f;
                            $isAncestor = str_starts_with($folder . '/', $f . '/');
                            $parentPath = dirname($f);
                            // Open (▼) only along the path to the active folder — everything
                            // else starts collapsed, matching what's actually shown below it.
                            $isOpen = $isActive || $isAncestor;
                            // Visible if top-level, or if the PARENT is open — not if $f
                            // itself is active/ancestor. Using the latter here missed a
                            // folder's own direct children when that folder was the active
                            // one being viewed (only ancestors *above* it counted as open).
                            $parentIsOpen = $parentPath === $folder || str_starts_with($folder . '/', $parentPath . '/');
                            $hasChildren = $folders->contains(fn ($x) => $x !== $f && str_starts_with($x.'/', rtrim($f, '/').'/'));
                        @endphp
                        <a href="{{ route('documents.index', ['folder' => $f]) }}"
                           class="list-group-item list-group-item-action doc-tree-link py-1 border-0 d-flex align-items-center tree-item {{ $isActive ? 'active' : '' }}"
                           data-depth="{{ $depth }}"
                           data-parent="{{ $parentPath }}"
                           data-path="{{ $f }}"
                           {{-- !important: this row's own d-flex class is display:flex !important
                                (every Bootstrap display utility is !important), which would
                                otherwise beat a plain inline display:none outright. --}}
                           style="padding-left:{{ 8 + $depth * 16 }}px;{{ $depth > 0 && !$parentIsOpen ? 'display:none!important' : '' }}">
                            @if($hasChildren)
                                <span class="tree-arrow doc-tree-arrow">{{ $isOpen ? '▼' : '▶' }}</span>
                            @else
                                <span class="doc-tree-spacer"></span>
                            @endif
                            <span class="doc-tree-icon">{{ $isActive ? '📂' : '📁' }}</span> {{ basename($f) }}
                            @foreach($folderTiers[$f] ?? [] as $tier)
                                @php $meta = \App\Models\LibraryFile::visibilityMeta()[$tier]; @endphp
                                <span class="badge doc-vis-pill bg-{{ $meta['color'] }}-subtle text-{{ $meta['color'] }}-emphasis border border-{{ $meta['color'] }}-subtle ms-1" title="{{ __('Contains :tier-visible files', ['tier' => $meta['label']]) }}">{{ $meta['icon'] }}</span>
                            @endforeach
                        </a>
                        @endif
                    @endforeach
                </div>
                <script>
                // A tree-item's own d-flex class is display:flex !important
                // (every Bootstrap display utility is !important), so a plain
                // style.display = 'none' from JS loses to it exactly like the
                // server-rendered inline style would — must set with priority.
                function setDocTreeItemHidden(el, hidden) {
                    if (hidden) { el.style.setProperty('display', 'none', 'important'); }
                    else { el.style.removeProperty('display'); }
                }
                document.querySelectorAll('.tree-arrow').forEach(function(arrow) {
                    arrow.addEventListener('click', function(e) {
                        e.preventDefault(); e.stopPropagation();
                        var item = this.closest('.tree-item');
                        var path = item.dataset.path;
                        var expanded = this.textContent.trim() === '▼';
                        this.textContent = expanded ? '▶' : '▼';
                        document.querySelectorAll('.tree-item').forEach(function(el) {
                            if (el.dataset.parent === path) {
                                setDocTreeItemHidden(el, expanded);
                                if (expanded) {
                                    var sub = el.querySelector('.tree-arrow');
                                    if (sub) { sub.textContent = '▶'; }
                                    document.querySelectorAll('.tree-item[data-parent="'+el.dataset.path+'"]').forEach(function(s){ setDocTreeItemHidden(s, true); });
                                }
                            }
                        });
                    });
                });
                </script>
            </div>

            {{-- New folder (instructors/bureau) --}}
            @if($canManage)
                <form method="POST" action="{{ route('documents.create-folder') }}" class="card dc-card p-2">
                    @csrf
                    <input type="hidden" name="parent" value="{{ $folder }}">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text">@icon('📁')+</span>
                        <input type="text" name="name" class="form-control" placeholder="{{ __('New folder') }}" required pattern="[a-zA-Z0-9_\- ]+">
                        <button class="btn btn-outline-primary">{{ __('Create') }}</button>
                    </div>
                    <small class="text-muted mt-1">{{ __('In:') }} {{ $folder }}</small>
                </form>
            @endif
        </div>

        {{-- File list --}}
        <div class="col-md-9">
            @if($canManage)
            <div id="dropZone" class="card dc-card" style="transition:background .2s">
                {{-- Drag-drop overlay --}}
                <div id="dropOverlay" class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center" style="display:none!important;background:rgba(0,102,204,.15);border:3px dashed #0066cc;border-radius:.375rem;z-index:10;pointer-events:none">
                    <span class="fs-4 text-primary fw-bold">@icon('📂') {{ __('Drop files here') }}</span>
                </div>
            @else
            <div class="card dc-card">
            @endif
                <div class="card-header py-2 d-flex justify-content-between align-items-center">
                    <nav aria-label="{{ __('Folder path') }}">
                        <ol class="breadcrumb mb-0 doc-breadcrumb">
                            <li class="breadcrumb-item {{ $folder === '/' ? 'active' : '' }}">
                                @if($folder === '/')
                                    <span>@icon('📂') {{ __('Root') }}</span>
                                @else
                                    <a href="{{ route('documents.index', ['folder' => '/']) }}" class="text-decoration-none">@icon('📂') {{ __('Root') }}</a>
                                @endif
                            </li>
                            @if($folder !== '/')
                                @php
                                    $parts = array_filter(explode('/', $folder));
                                    $path = '';
                                @endphp
                                @foreach($parts as $part)
                                    @php $path .= '/' . $part; @endphp
                                    <li class="breadcrumb-item {{ $path === $folder ? 'active' : '' }}">
                                        @if($path === $folder)
                                            <span>{{ $part }}</span>
                                        @else
                                            <a href="{{ route('documents.index', ['folder' => $path]) }}" class="text-decoration-none">{{ $part }}</a>
                                        @endif
                                    </li>
                                @endforeach
                            @endif
                        </ol>
                    </nav>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">{{ $subfolders->count() }} {{ __('folders') }}, {{ $files->count() }} {{ __('files') }}</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width:40px"></th>
                                <th>{{ __('Name') }}</th>
                                <th>{{ __('Size') }}</th>
                                <th>{{ __('Access') }}</th>
                                <th>{{ __('Date') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        {{-- Parent folder link --}}
                        @if($folder !== '/')
                            @php $parent = dirname($folder) === '.' ? '/' : dirname($folder); @endphp
                            <tr style="cursor:pointer" onclick="window.location='{{ route('documents.index', ['folder' => $parent]) }}'">
                                <td>📁</td>
                                <td colspan="5"><a href="{{ route('documents.index', ['folder' => $parent]) }}" class="text-decoration-none">..</a></td>
                            </tr>
                        @endif

                        {{-- Subfolders --}}
                        @foreach($subfolders as $sf)
                            <tr style="cursor:pointer" onclick="window.location='{{ route('documents.index', ['folder' => $sf]) }}'">
                                <td>📁</td>
                                <td colspan="5">
                                    <a href="{{ route('documents.index', ['folder' => $sf]) }}" class="text-decoration-none fw-bold">{{ basename($sf) }}</a>
                                    @foreach($folderTiers[$sf] ?? [] as $tier)
                                        @php $meta = \App\Models\LibraryFile::visibilityMeta()[$tier]; @endphp
                                        <span class="badge doc-vis-pill bg-{{ $meta['color'] }}-subtle text-{{ $meta['color'] }}-emphasis border border-{{ $meta['color'] }}-subtle" title="{{ __('Contains :tier-visible files', ['tier' => $meta['label']]) }}">{{ $meta['icon'] }}</span>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach

                        {{-- Files --}}
                        @foreach($files as $f)
                                <tr>
                                    <td>
                                        @if($f->hasThumb())
                                            <img src="{{ route('documents.thumb', $f) }}" alt="{{ $f->original_name }}" style="max-width:36px;max-height:36px;border-radius:3px" loading="lazy">
                                        @else
                                            @php $ext = pathinfo($f->original_name, PATHINFO_EXTENSION); @endphp
                                            @if(in_array($ext, ['pdf'])) @icon('📄')                                             @elseif(in_array($ext, ['doc','docx'])) @icon('📝')                                             @elseif(in_array($ext, ['xls','xlsx'])) @icon('📊')                                             @elseif(in_array($ext, ['ppt','pptx'])) @icon('📽️')                                             @elseif(in_array($ext, ['zip','rar','7z'])) @icon('📦')                                             @else @icon('📎')                                             @endif
                                        @endif
                                    </td>
                                    <td>
                                        <a href="{{ route('documents.download', $f) }}">{{ $f->original_name }}</a>
                                        @if($f->description)<br><small class="text-muted">{{ $f->description }}</small>@endif
                                    </td>
                                    <td class="text-nowrap small">{{ $f->humanSize() }}</td>
                                    <td>
                                        @if($canManage)
                                            {{-- Inline visibility toggle --}}
                                            <form method="POST" action="{{ route('documents.update', $f) }}" class="d-inline">
                                                @csrf @method('PUT')
                                                <input type="hidden" name="folder" value="{{ $f->folder }}">
                                                <select name="visibility" class="form-select form-select-sm py-0" style="font-size:0.75rem;width:auto;display:inline" onchange="this.form.submit()">
                                                    @foreach(\App\Models\LibraryFile::visibilityMeta() as $v => $meta)
                                                        <option value="{{ $v }}" {{ $f->visibility === $v ? 'selected' : '' }}>@icon($meta['icon']) {{ $meta['label'] }}</option>
                                                    @endforeach
                                                </select>
                                            </form>
                                        @else
                                            @php $meta = \App\Models\LibraryFile::visibilityMeta()[$f->visibility] ?? null; @endphp
                                            @if($meta)
                                                <span class="badge bg-{{ $meta['color'] }}-subtle text-{{ $meta['color'] }}-emphasis border border-{{ $meta['color'] }}-subtle">@icon($meta['icon']) {{ $meta['label'] }}</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-nowrap small">
                                        {{ $f->created_at->format('d/m/Y') }}
                                        @if($f->uploader)<br><span class="text-muted">{{ $f->uploader->detail?->first_name }}</span>@endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('documents.download', $f) }}" class="btn btn-sm btn-outline-primary py-0">⬇</a>
                                        @if($canManage)
                                            <form method="POST" action="{{ route('documents.destroy', $f) }}" class="d-inline" data-confirm="{{ __('Delete this file?') }}" data-confirm-style="danger" data-confirm-btn="{{ __('Delete') }}">
                                                @csrf @method('DELETE')
                                                <button class="btn btn-sm btn-outline-danger py-0">✕</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach

                        @if($subfolders->isEmpty() && $files->isEmpty())
                            <tr><td colspan="6" class="text-muted text-center py-4">📭 {{ __('Empty folder.') }}</td></tr>
                        @endif
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- Visibility legend --}}
            <div class="d-flex flex-wrap gap-2 mt-2">
                @foreach(\App\Models\LibraryFile::visibilityMeta() as $meta)
                    <span class="badge doc-vis-pill bg-{{ $meta['color'] }}-subtle text-{{ $meta['color'] }}-emphasis border border-{{ $meta['color'] }}-subtle">@icon($meta['icon']) {{ $meta['description'] }}</span>
                @endforeach
            </div>
        </div>
    </div>

    @if($canManage)
    <script>
    (function(){
        const zone = document.getElementById('dropZone');
        const overlay = document.getElementById('dropOverlay');
        let dragCounter = 0;

        zone.addEventListener('dragenter', e => { e.preventDefault(); dragCounter++; overlay.style.cssText='display:flex!important;position:absolute;top:0;left:0;width:100%;height:100%;background:rgba(0,102,204,.15);border:3px dashed #0066cc;border-radius:.375rem;z-index:10;pointer-events:none;align-items:center;justify-content:center'; });
        zone.addEventListener('dragleave', e => { e.preventDefault(); if(--dragCounter<=0){dragCounter=0; overlay.style.display='none';} });
        zone.addEventListener('dragover', e => e.preventDefault());
        zone.addEventListener('drop', e => {
            e.preventDefault(); dragCounter=0; overlay.style.display='none';
            const files = e.dataTransfer.files;
            if(!files.length) return;
            const fd = new FormData();
            fd.append('_token', '{{ csrf_token() }}');
            fd.append('folder', '{{ $folder }}');
            fd.append('visibility', 'members');
            for(let i=0;i<files.length;i++) fd.append('files[]', files[i]);
            const btn = document.createElement('div');
            btn.className='alert alert-info py-2 mt-2';
            btn.textContent='@icon('⏳') {{ __("Uploading") }} '+files.length+' {{ __("file(s)…") }}';
            zone.after(btn);
            fetch('{{ route("documents.upload") }}', {method:'POST', body:fd})
                .then(r => { if(r.ok||r.redirected) location.reload(); else btn.textContent='@icon('❌') {{ __("Upload failed") }}'; })
                .catch(() => btn.textContent='@icon('❌') {{ __("Upload failed") }}');
        });
    })();
    </script>
    @endif

    {{-- My Personal Documents --}}
    @if($myDocuments->isNotEmpty())
    <div class="card dc-card mt-4">
        <div class="card-header py-2 d-flex justify-content-between">
            <span>@icon('🗂️') {{ __('My Documents') }}</span>
            <a href="{{ route('profile.show') }}?tab=medical" class="btn btn-sm btn-outline-primary py-0">{{ __('Manage in Profile') }}</a>
        </div>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead><tr><th>{{ __('Name') }}</th><th>{{ __('Category') }}</th><th>{{ __('Date') }}</th><th>{{ __('Status') }}</th><th></th></tr></thead>
                <tbody>
                @foreach($myDocuments as $doc)
                    <tr>
                        <td>{{ $doc->original_filename }}</td>
                        <td><span class="badge bg-{{ $doc->category === 'medical' ? 'danger' : ($doc->category === 'certification' ? 'primary' : 'secondary') }}">{{ ucfirst($doc->category) }}</span></td>
                        <td class="small">{{ $doc->date_established?->format('d/m/Y') ?? '—' }}</td>
                        <td>
                            @if($doc->is_verified) <span class="badge bg-success">{{ __('Verified') }}</span>
                            @else <span class="badge bg-warning text-dark">{{ __('Pending') }}</span>
                            @endif
                            @if($doc->isExpired()) <span class="badge bg-danger">{{ __('Expired') }}</span> @endif
                        </td>
                        <td><a href="{{ route('profile.document.download', $doc) }}" class="btn btn-sm btn-outline-primary py-0">📥</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

    @push('styles')
    <style>
        .doc-tree-link { font-size: 13px; border-left: 3px solid transparent; }
        .doc-tree-arrow, .doc-tree-spacer {
            display: inline-flex; flex: 0 0 20px; width: 20px;
            align-items: center; justify-content: center;
        }
        .doc-tree-arrow { font-size: 14px; color: var(--bs-secondary-color); cursor: pointer; }
        .doc-tree-icon { margin-right: 2px; }
        .doc-tree-link.active {
            background: var(--bs-primary-bg-subtle) !important;
            color: var(--bs-primary-text-emphasis) !important;
            border-left-color: var(--bs-primary) !important;
            font-weight: 600;
        }
        .doc-tree-link.active .doc-tree-arrow { color: var(--bs-primary-text-emphasis); }
        .doc-vis-pill { font-size: 11px; padding: .2em .45em; }
        .doc-breadcrumb { --bs-breadcrumb-divider-color: var(--bs-secondary-color); }
    </style>
    @endpush
</x-layout>
