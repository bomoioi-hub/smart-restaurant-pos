@php($cls = ['ok' => 'success', 'limited' => 'warning', 'insufficient' => 'secondary'][$model->status] ?? 'secondary')
<span class="badge badge-soft-{{ $cls }}">{{ \App\Models\AiModel::STATUS_LABELS[$model->status] ?? $model->status }}</span>
