<?php

namespace App\Http\Controllers;

use App\AcademySection;
use App\AcademyVideo;
use App\Services\AcademyService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The academy pages of the support team: sections and their videos. The player page is opened by the apps.
 */
class AcademyController extends Controller
{
    private $service;

    public function __construct(AcademyService $service)
    {
        $this->service = $service;
    }

    public function sections()
    {
        $sections = AcademySection::ordered()->withCount('videos')->get();

        return view('academy.sections', compact('sections'));
    }

    public function storeSection(Request $request)
    {
        $data = $this->sectionData($request);
        $data['created_by'] = $request->user()->id;
        AcademySection::create($data);

        return redirect()->route('academy.sections')->with('status', ['success' => 1, 'msg' => __('academy.saved')]);
    }

    public function updateSection(Request $request, $id)
    {
        AcademySection::findOrFail($id)->update($this->sectionData($request));

        return redirect()->route('academy.sections')->with('status', ['success' => 1, 'msg' => __('academy.saved')]);
    }

    public function destroySection($id)
    {
        $section = AcademySection::withCount('videos')->findOrFail($id);
        if ($section->videos_count > 0) {
            return redirect()->route('academy.sections')->with('status', ['success' => 0, 'msg' => __('academy.section_not_empty')]);
        }
        $section->delete();

        return redirect()->route('academy.sections')->with('status', ['success' => 1, 'msg' => __('academy.deleted')]);
    }

    public function videos(Request $request)
    {
        $sections = AcademySection::ordered()->get();
        $section_id = $request->integer('section_id') ?: null;
        $videos = AcademyVideo::with('section')
            ->when($section_id, fn ($q) => $q->where('section_id', $section_id))
            ->join('academy_sections', 'academy_sections.id', '=', 'academy_videos.section_id')
            ->orderBy('academy_sections.sort_order')->orderBy('academy_sections.id')
            ->orderBy('academy_videos.sort_order')->orderBy('academy_videos.id')
            ->select('academy_videos.*')
            ->get();

        return view('academy.videos', compact('sections', 'videos', 'section_id'));
    }

    public function createVideo(Request $request)
    {
        $sections = AcademySection::ordered()->get();
        if ($sections->isEmpty()) {
            return redirect()->route('academy.sections')->with('status', ['success' => 0, 'msg' => __('academy.add_section_first')]);
        }
        $video = new AcademyVideo(['section_id' => $request->integer('section_id') ?: null, 'is_active' => true, 'sort_order' => 0]);

        return view('academy.video_form', compact('sections', 'video'));
    }

    public function storeVideo(Request $request)
    {
        $data = $this->videoData($request);
        $data['created_by'] = $request->user()->id;
        $video = AcademyVideo::create($data);

        return redirect()->route('academy.videos', ['section_id' => $video->section_id])
            ->with('status', ['success' => 1, 'msg' => __('academy.saved')]);
    }

    public function editVideo($id)
    {
        $video = AcademyVideo::findOrFail($id);
        $sections = AcademySection::ordered()->get();

        return view('academy.video_form', compact('sections', 'video'));
    }

    public function updateVideo(Request $request, $id)
    {
        $video = AcademyVideo::findOrFail($id);
        $video->update($this->videoData($request, $video));

        return redirect()->route('academy.videos', ['section_id' => $video->section_id])
            ->with('status', ['success' => 1, 'msg' => __('academy.saved')]);
    }

    public function destroyVideo($id)
    {
        $video = AcademyVideo::findOrFail($id);
        $video->delete();

        return redirect()->route('academy.videos', ['section_id' => $video->section_id])
            ->with('status', ['success' => 1, 'msg' => __('academy.deleted')]);
    }

    /**
     * The page the apps open inside their own window: the provider's player on a page of this site.
     * The address is signed and lasts a few hours, so it needs no login.
     */
    public function player($id)
    {
        $video = AcademyVideo::where('is_active', true)
            ->whereHas('section', fn ($q) => $q->where('is_active', true))
            ->findOrFail($id);

        return response()->view('academy.player', compact('video'))
            ->header('Cache-Control', 'no-store')
            ->header('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    private function sectionData(Request $request): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ]);

        return [
            'name' => trim($data['name']),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }

    private function videoData(Request $request, ?AcademyVideo $current = null): array
    {
        $data = $request->validate([
            'section_id' => ['required', 'integer', Rule::exists('academy_sections', 'id')],
            'url' => 'required|string|max:500',
            'title' => 'nullable|string|max:200',
            'description' => 'nullable|string|max:2000',
            'sort_order' => 'nullable|integer|min:0|max:100000',
            'is_active' => 'nullable|boolean',
        ]);

        $parsed = $this->service->parse($data['url']);
        if (! $parsed) {
            throw ValidationException::withMessages(['url' => __('academy.bad_url')]);
        }

        $same = $current && $current->provider === $parsed['provider']
            && $current->video_id === $parsed['video_id'] && $current->video_hash === $parsed['video_hash'];

        $info = ['error' => null, 'title' => null, 'thumbnail' => $current?->thumbnail_url];
        if (! $same) {
            $info = $this->service->inspect($parsed);
            if ($info['error']) {
                throw ValidationException::withMessages(['url' => __($info['error'])]);
            }
        }

        $title = trim((string) ($data['title'] ?? '')) ?: ($info['title'] ?? null);
        if (! $title) {
            throw ValidationException::withMessages(['title' => __('academy.title_required')]);
        }

        return $parsed + [
            'section_id' => (int) $data['section_id'],
            'url' => trim($data['url']),
            'title' => $title,
            'description' => trim((string) ($data['description'] ?? '')) ?: null,
            'thumbnail_url' => $info['thumbnail'],
            'sort_order' => (int) ($data['sort_order'] ?? 0),
            'is_active' => (bool) ($data['is_active'] ?? false),
        ];
    }
}
