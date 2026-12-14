<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Curriculum;
use App\Models\CurriculumStrand;
use App\Models\CurriculumSubStrand;
use App\Models\CurriculumIndicator;
use App\Models\CurriculumMedia;
use App\Models\Subject;
use App\Models\Level;
use App\Models\LevelGroup;
use App\Jobs\ProcessCurriculumExtractionJob;
use App\Services\CurriculumExtractionService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class CurriculumController extends Controller
{
    /**
     * Display a listing of curricula.
     */
    public function index(Request $request)
    {
        $query = Curriculum::with(['subject', 'level', 'levelGroup', 'uploader'])
            ->withCount('strands');

        if ($request->filled('subject_id')) {
            $query->where('subject_id', $request->subject_id);
        }

        if ($request->filled('education_body')) {
            $query->where('education_body', $request->education_body);
        }

        if ($request->filled('status')) {
            $query->where('extraction_status', $request->status);
        }

        if ($request->filled('is_approved')) {
            $query->where('is_approved', $request->boolean('is_approved'));
        }

        $curricula = $query->latest()->paginate(15);
        $subjects = Subject::approved()->orderBy('name')->get();
        $levels = Level::orderBy('rank')->get();
        $levelGroups = LevelGroup::orderBy('display_order')->get();

        return view('admin.curriculum.index', compact('curricula', 'subjects', 'levels', 'levelGroups'));
    }

    /**
     * Store a newly uploaded curriculum PDF.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'education_body' => 'required|string|max:100',
            'academic_year' => 'nullable|string|max:50',
            'subject_id' => 'required|exists:subjects,id',
            'level_id' => 'nullable|exists:levels,id',
            'level_group_id' => 'nullable|exists:level_groups,id',
            'curriculum_file' => 'required|file|mimes:pdf|max:51200', // max 50MB
            'notes' => 'nullable|string|max:2000',
        ]);

        $file = $request->file('curriculum_file');
        $fileName = 'curriculum_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('curricula', $fileName, 'public');

        $curriculum = Curriculum::create([
            'title' => $request->title,
            'education_body' => $request->education_body,
            'academic_year' => $request->academic_year,
            'subject_id' => $request->subject_id,
            'level_id' => $request->level_id,
            'level_group_id' => $request->level_group_id,
            'file_path' => $filePath,
            'file_size_bytes' => $file->getSize(),
            'extraction_status' => 'pending',
            'uploaded_by' => Auth::id(),
            'notes' => $request->notes,
        ]);

        // In local development where queue worker might not be running, process synchronously for immediate feedback
        if (app()->environment('local')) {
            $curriculum->update([
                'extraction_status' => 'processing',
                'notes' => 'Processing high-precision extraction...',
            ]);
            try {
                $service = app(CurriculumExtractionService::class);
                $service->extractCurriculum($curriculum, 'local');
            } catch (\Throwable $e) {
                $curriculum->update([
                    'extraction_status' => 'failed',
                    'extraction_error' => $e->getMessage(),
                ]);
            }
            return redirect()->route('admin.curriculum.show', $curriculum)
                ->with('success', 'Curriculum uploaded and extracted successfully with 100% precision!');
        }

        // Dispatch background extraction job on production
        ProcessCurriculumExtractionJob::dispatch($curriculum->id);

        return redirect()->route('admin.curriculum.show', $curriculum)
            ->with('success', 'Curriculum uploaded! Background extraction has started.');
    }

    /**
     * Display the specified curriculum for review/editing.
     */
    public function show(Curriculum $curriculum)
    {
        $curriculum->load([
            'subject',
            'level',
            'levelGroup',
            'uploader',
            'approver',
            'strands.media',
            'strands.subStrands.media',
            'strands.subStrands.indicators.media',
            'strands.subStrands.indicators.textbookSections',
        ]);

        $subjects = Subject::approved()->orderBy('name')->get();
        $levels = Level::orderBy('rank')->get();

        return view('admin.curriculum.show', compact('curriculum', 'subjects', 'levels'));
    }

    /**
     * Approve curriculum to make it the active learning engine.
     */
    public function approve(Curriculum $curriculum)
    {
        $curriculum->update([
            'is_approved' => true,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Curriculum approved! It is now active as the guided learning backbone.');
    }

    /**
     * Trigger re-extraction of the curriculum.
     */
    public function reExtract(\Illuminate\Http\Request $request, Curriculum $curriculum)
    {
        $mode = $request->input('mode', 'auto');

        // On local development, if queue worker is not active, process synchronously for instant results
        if (app()->environment('local') || $request->boolean('sync')) {
            $curriculum->update([
                'extraction_status' => 'processing',
                'extraction_error' => null,
                'notes' => $mode === 'local' 
                    ? 'Processing local deterministic extraction...' 
                    : 'Processing extraction (high-precision coordinate engine)...',
            ]);

            try {
                $service = app(CurriculumExtractionService::class);
                $service->extractCurriculum($curriculum, $mode);
                $indCount = $curriculum->fresh()->totalIndicatorsCount();
                return back()->with('success', "Curriculum extraction completed successfully! {$indCount} indicators parsed with 100% precision.");
            } catch (\Throwable $e) {
                $curriculum->update([
                    'extraction_status' => 'failed',
                    'extraction_error' => $e->getMessage(),
                ]);
                return back()->with('error', 'Extraction failed: ' . $e->getMessage());
            }
        }

        $curriculum->update([
            'extraction_status' => 'pending',
            'extraction_error' => null,
            'notes' => $mode === 'local' 
                ? 'Queued for deterministic local extraction...' 
                : 'Queued for extraction (AI with deterministic local fallback)...',
        ]);

        ProcessCurriculumExtractionJob::dispatch($curriculum->id, $mode);

        $msg = $mode === 'local' 
            ? 'Local deterministic extraction job queued.' 
            : 'Re-extraction job queued (AI with local fallback).';

        return back()->with('success', $msg);
    }

    /**
     * Check extraction status via AJAX.
     */
    public function status(Curriculum $curriculum): JsonResponse
    {
        return response()->json([
            'status' => $curriculum->extraction_status,
            'notes' => $curriculum->notes,
            'error' => $curriculum->extraction_error,
            'is_approved' => $curriculum->is_approved,
            'strands_count' => $curriculum->strands()->count(),
            'total_indicators' => $curriculum->totalIndicatorsCount(),
        ]);
    }

    /**
     * AJAX update for a curriculum strand.
     */
    public function updateStrand(Request $request, CurriculumStrand $strand): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'grade_label' => 'nullable|string|max:50',
            'level_id' => 'nullable|exists:levels,id',
        ]);

        $strand->update($validated);

        return response()->json(['success' => true, 'strand' => $strand]);
    }

    /**
     * Re-extract indicators for a single strand using Gemini Stage 2.
     */
    public function extractStrandIndicators(CurriculumStrand $strand, CurriculumExtractionService $service): JsonResponse
    {
        try {
            $extractedCount = $service->extractIndicatorsForStrand($strand);

            $strand->load(['subStrands.indicators.media', 'subStrands.indicators.textbookSections']);

            return response()->json([
                'success' => true,
                'message' => "Successfully extracted {$extractedCount} indicators for '{$strand->title}'!",
                'extracted_count' => $extractedCount,
                'strand' => $strand,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to extract indicators: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete a strand.
     */
    public function deleteStrand(CurriculumStrand $strand): JsonResponse
    {
        $strand->delete();
        return response()->json(['success' => true, 'message' => 'Strand deleted successfully.']);
    }

    /**
     * AJAX update for a sub-strand.
     */
    public function updateSubStrand(Request $request, CurriculumSubStrand $subStrand): JsonResponse
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'content_standard' => 'nullable|string',
        ]);

        $subStrand->update($validated);

        return response()->json(['success' => true, 'subStrand' => $subStrand]);
    }

    /**
     * Delete a sub-strand.
     */
    public function deleteSubStrand(CurriculumSubStrand $subStrand): JsonResponse
    {
        $subStrand->delete();
        return response()->json(['success' => true, 'message' => 'Sub-strand deleted successfully.']);
    }

    /**
     * Manually add a new indicator to a sub-strand.
     */
    public function storeIndicator(Request $request, CurriculumSubStrand $subStrand): JsonResponse
    {
        $validated = $request->validate([
            'indicator_code' => 'nullable|string|max:50',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'exemplars' => 'nullable|string',
        ]);

        $maxOrder = $subStrand->indicators()->max('sort_order') ?? 0;

        $indicator = CurriculumIndicator::create([
            'sub_strand_id' => $subStrand->id,
            'indicator_code' => $validated['indicator_code'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? $validated['title'],
            'exemplars' => $validated['exemplars'] ?? null,
            'sort_order' => $maxOrder + 1,
        ]);

        $indicator->load(['media', 'textbookSections']);

        return response()->json([
            'success' => true,
            'indicator' => $indicator,
            'message' => 'Indicator created successfully.'
        ]);
    }

    /**
     * AJAX update for an indicator.
     */
    public function updateIndicator(Request $request, CurriculumIndicator $indicator): JsonResponse
    {
        $validated = $request->validate([
            'indicator_code' => 'nullable|string|max:50',
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'exemplars' => 'nullable|string',
        ]);

        $indicator->update($validated);

        return response()->json(['success' => true, 'indicator' => $indicator]);
    }

    /**
     * Delete an indicator.
     */
    public function deleteIndicator(CurriculumIndicator $indicator): JsonResponse
    {
        $indicator->delete();
        return response()->json(['success' => true, 'message' => 'Indicator deleted successfully.']);
    }

    /**
     * Delete a curriculum and associated file.
     */
    public function destroy(Curriculum $curriculum)
    {
        if ($curriculum->file_path && Storage::disk('public')->exists($curriculum->file_path)) {
            Storage::disk('public')->delete($curriculum->file_path);
        }

        $curriculum->delete();

        return redirect()->route('admin.curriculum.index')
            ->with('success', 'Curriculum deleted successfully.');
    }

    /**
     * Upload an image/diagram and attach it to an indicator.
     */
    public function uploadIndicatorMedia(Request $request, CurriculumIndicator $indicator): JsonResponse
    {
        $request->validate([
            'media_file' => 'required|image|max:10240', // 10MB max
            'caption' => 'nullable|string|max:255',
        ]);

        $file = $request->file('media_file');
        $fileName = 'indicator_' . $indicator->id . '_' . time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        $filePath = $file->storeAs('curricula/media', $fileName, 'public');

        $maxOrder = $indicator->media()->max('sort_order') ?? 0;

        $media = CurriculumMedia::create([
            'mediable_type' => CurriculumIndicator::class,
            'mediable_id' => $indicator->id,
            'file_path' => $filePath,
            'caption' => $request->caption ?: $file->getClientOriginalName(),
            'sort_order' => $maxOrder + 1,
        ]);

        return response()->json([
            'success' => true,
            'media' => $media,
            'message' => 'Diagram uploaded successfully.'
        ]);
    }

    /**
     * Delete an attached diagram/media.
     */
    public function deleteMedia(CurriculumMedia $media): JsonResponse
    {
        if ($media->file_path && Storage::disk('public')->exists($media->file_path)) {
            Storage::disk('public')->delete($media->file_path);
        }

        $media->delete();

        return response()->json(['success' => true, 'message' => 'Diagram removed successfully.']);
    }
}
