@extends('layouts.app')
@section('title', 'Insight '.$insight->period_start->translatedFormat('d M').' – '.$insight->period_end->translatedFormat('d M Y'))
@section('subtitle', \App\Models\AiInsight::ROUTE_LABELS[$insight->route].' · dibuat '.$insight->created_at->translatedFormat('d M Y H:i').($insight->creator ? ' oleh '.$insight->creator->name : ''))
@section('content')
<div class="mb-3"><a href="{{ route('ai.insights.index') }}" class="text-decoration-none"><i class="bi bi-arrow-left"></i> Insight Bisnis</a></div>
@if ($insight->fallback_reason)<div class="alert alert-secondary small">{{ $insight->fallback_reason }}</div>@endif
@include('ai._insight-body')
@endsection
