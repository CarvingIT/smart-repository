@extends('layouts.app', ['class' => 'off-canvas-sidebar'])

@section('content')
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-10">
            <div class="card">
                <div class="card-header card-header-primary">
                    <h4 class="card-title mb-0">{{ __('My Purchased Volumes, Issues & Articles') }}</h4>
                </div>
                <div class="card-body">
                    @if(session('alert-success'))
                        <div class="alert alert-success">{{ session('alert-success') }}</div>
                    @endif

                    @forelse($purchases as $purchase)
                        <div class="p-3 mb-3 border rounded" style="background: #fafafa;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <h5 class="mb-0" style="color: #222;">
                                        {{ optional($purchase['collection'])->name ?? __('Collection') }}
                                        <span class="badge badge-info ml-2">{{ ucfirst($purchase['purchase_scope']) }}</span>
                                    </h5>
                                    @if(!empty($purchase['selected_labels']))
                                        <small class="text-muted">{{ implode(', ', $purchase['selected_labels']) }}</small>
                                    @endif
                                </div>
                                <div class="text-right">
                                    <small class="text-muted">
                                        {{ __('Valid Till') }}:
                                        <strong>{{ $purchase['till_date'] ? \Carbon\Carbon::parse($purchase['till_date'])->format('d M Y') : __('Lifetime') }}</strong>
                                    </small>
                                </div>
                            </div>

                            <ul class="list-group">
                                @foreach($purchase['documents'] as $doc)
                                    <li class="list-group-item d-flex justify-content-between align-items-center">
                                        <span>{{ $doc->title }}</span>
                                        <a href="/collection/{{ $doc->collection_id }}/document/{{ $doc->id }}/doc-viewer" class="btn btn-sm btn-primary" target="_blank">
                                            {{ __('Read Online') }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <p class="text-muted mb-0">{{ __('You have no active purchased volumes, issues, or articles.') }}</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
