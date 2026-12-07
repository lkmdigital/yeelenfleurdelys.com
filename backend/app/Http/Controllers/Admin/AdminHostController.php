<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AdminNote;
use Illuminate\Http\Request;

/**
 * Controller pour la gestion des hôtes par les admins
 */
class AdminHostController extends Controller
{
    /**
     * Liste des hôtes avec filtres
     */
    public function index(Request $request)
    {
        $query = User::where('role', 'host')
            ->with(['roles', 'accommodations']);

        // Filtres
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('establishment_name', 'like', "%{$search}%")
                  ->orWhereHas('accommodations', fn ($a) => $a->where('name', 'like', "%{$search}%"));
            });
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        if ($request->has('profile_verified')) {
            $query->where('profile_verified', $request->profile_verified === 'true');
        }

        // Pagination
        $perPage = $request->get('per_page', 15);
        $hosts = $query->paginate($perPage);

        return response()->json([
            'data' => $hosts->items(),
            'pagination' => [
                'current_page' => $hosts->currentPage(),
                'last_page' => $hosts->lastPage(),
                'per_page' => $hosts->perPage(),
                'total' => $hosts->total(),
            ],
        ]);
    }

    /**
     * Détails d'un hôte
     */
    public function show($id)
    {
        $host = User::where('role', 'host')
            ->with([
                'roles',
                'accommodations',
                'adminNotes.creator',
            ])
            ->findOrFail($id);

        $this->authorize('view', $host);

        return response()->json(['data' => $host]);
    }

    /**
     * Suspendre un hôte
     */
    public function suspend(Request $request, $id)
    {
        $host = User::where('role', 'host')->findOrFail($id);
        $this->authorize('suspend', $host);

        $host->update(['status' => 'suspended']);

        return response()->json([
            'message' => 'Partenaire suspendu avec succès',
            'data' => $host,
        ]);
    }

    /**
     * Retirer le statut hôte
     */
    public function removeHostStatus(Request $request, $id)
    {
        $host = User::where('role', 'host')->findOrFail($id);
        $this->authorize('removeHostStatus', $host);

        // Retirer le rôle hôte
        $host->update(['role' => 'user']);

        return response()->json([
            'message' => 'Statut partenaire retiré avec succès',
            'data' => $host,
        ]);
    }

    /**
     * Ajouter une note interne
     */
    public function addNote(Request $request, $id)
    {
        $host = User::where('role', 'host')->findOrFail($id);
        $this->authorize('createInternalNotes', $host);

        $validated = $request->validate([
            'note' => 'required|string|max:5000',
            'visibility' => ['required', 'in:admin,gerant,admin_gerant'],
            'is_important' => 'boolean',
        ]);

        $note = AdminNote::create([
            'noteable_type' => User::class,
            'noteable_id' => $host->id,
            'created_by' => $request->user()->id,
            'note' => $validated['note'],
            'visibility' => $validated['visibility'],
            'is_important' => $validated['is_important'] ?? false,
        ]);

        return response()->json([
            'message' => 'Note ajoutée avec succès',
            'data' => $note->load('creator'),
        ], 201);
    }

    /**
     * Liste des établissements d'un hôte
     */
    public function accommodations($id)
    {
        $host = User::where('role', 'host')->findOrFail($id);
        $this->authorize('view', $host);

        $accommodations = $host->accommodations()
            ->with(['images', 'reviews'])
            ->paginate(15);

        return response()->json(['data' => $accommodations]);
    }
}

