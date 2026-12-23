@extends('template.master')

@section('title', 'Historique — Chambre ' . $room->number)

@section('content')
{{--
    Cette vue manquait : RoomController::statusHistory() la rendait, la page
    /room/{id}/status-history renvoyait donc « View [room.status-history]
    not found ».

    Les statuts sont stockes en identifiants numeriques dans
    room_status_history ; on les traduit ici via la table room_statuses.
--}}
@php
    $libelles = \DB::table('room_statuses')->pluck('name', 'id');
    $nomStatut = fn ($id) => $id ? ($libelles[$id] ?? 'Statut #'.$id) : '—';
@endphp

<div class="container-fluid py-4">

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h4 class="mb-1">Historique des statuts</h4>
            <p class="text-muted mb-0">
                Chambre <strong>{{ $room->number }}</strong>
                @if($room->name) — {{ $room->name }} @endif
            </p>
        </div>
        <a href="{{ route('room.index') }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Retour aux chambres
        </a>
    </div>

    <div class="card shadow-sm">
        <div class="card-body p-0">
            @if($statusChanges->isEmpty())
                <div class="text-center text-muted py-5">
                    <i class="fas fa-clock-rotate-left fa-2x mb-3 d-block opacity-50"></i>
                    <p class="mb-0">Aucun changement de statut enregistré pour cette chambre.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Ancien statut</th>
                                <th>Nouveau statut</th>
                                <th>Par</th>
                                <th>Motif</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($statusChanges as $changement)
                                <tr>
                                    <td style="white-space:nowrap">
                                        {{ $changement->changed_at
                                            ? \Carbon\Carbon::parse($changement->changed_at)->format('d/m/Y H:i')
                                            : '—' }}
                                    </td>
                                    <td><span class="badge bg-secondary">{{ $nomStatut($changement->old_status_id) }}</span></td>
                                    <td><span class="badge bg-primary">{{ $nomStatut($changement->new_status_id) }}</span></td>
                                    <td>{{ optional(\App\Models\User::find($changement->changed_by))->name ?? 'Système' }}</td>
                                    <td>{{ $changement->reason ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

</div>
@endsection
