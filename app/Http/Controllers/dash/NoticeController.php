<?php

namespace App\Http\Controllers\dash;

use App\Http\Controllers\Controller;
use App\Models\notice\NoticeModel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class NoticeController extends Controller
{
    public function index()
    {
        $page_title = "নোটিশ";
        $notices = NoticeModel::orderBy('order', 'asc')->get();
        return view('dashboard.notice.notice', compact('page_title', 'notices'));
    }

    public function createnotice()
    {
        $page_title = "নোটিশ যুক্ত করুন";
        return view('dashboard.notice.create-notice', compact('page_title'));
    }

    public function store(Request $request)
    {
        // Validate the form input
        $validatedData = $request->validate([
            'topic' => 'required|string|max:255',
            'description' => 'nullable|string', // Description can be null
            'file_upload' => 'nullable|mimes:pdf,doc,docx,csv,xls,xlsx|max:2048', // File can be null
        ]);

        do {
            $page_url = now()->format('Ymd') . '-' . Str::lower(Str::random(8));
        } while (NoticeModel::where('page_url', $page_url)->exists());

        $official = new NoticeModel();
        $optimizer = new \App\Services\ImageOptimizer();
        // Handle file upload if present
        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $ext = \App\Support\UploadName::extension($file, \App\Support\UploadName::DOCUMENTS);
            $fileName = time() . '_' . Str::random(10) . '.' . $ext;
            $file->move(public_path('attestments'), $fileName);
            $official->file_path = 'attestments/' . $fileName;
        }

        $official->topic = $validatedData['topic'];
        $official->description = $optimizer->optimizeHtmlContent($validatedData['description'] ?? null); // Save null if not provided
        $official->page_url = $page_url;
        $official->save();

        // Redirect back with success message
        return redirect()->route('notice')->with('success', "সফলভাবে {$validatedData['topic']} নোটিশ যুক্ত হয়েছে");
    }

    public function edit($id)
    {
        $page_title = 'নোটিশ সম্পাদনা করুন';
        $page = NoticeModel::findOrFail($id);
        return view('dashboard.notice.create-notice', compact('page_title', 'page'));
    }
    public function update(Request $request, $id)
    {
        $notice = NoticeModel::findOrFail($id);
        // Validate the form input
        $validatedData = $request->validate([
            'topic' => 'required|string|max:255',
            'description' => 'nullable|string', // Description can be null
            'file_upload' => 'nullable|mimes:pdf,doc,docx,csv,xls,xlsx|max:2048', // File can be null
        ]);

        $oldFilePath = null;
        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $ext = \App\Support\UploadName::extension($file, \App\Support\UploadName::DOCUMENTS);
            $fileName = time() . '_' . Str::random(10) . '.' . $ext;
            $file->move(public_path('attestments'), $fileName);

            $oldFilePath = $notice->file_path;
            $notice->file_path = 'attestments/' . $fileName;
        }

        // Save form data to the database first
        $optimizer = new \App\Services\ImageOptimizer();
        $notice->topic = $validatedData['topic'];
        $notice->description = $optimizer->optimizeHtmlContent($validatedData['description'] ?? null); // Save null if not provided
        $notice->save();

        // Remove old file only after DB save succeeds
        if ($oldFilePath && file_exists(public_path($oldFilePath))) {
            @unlink(public_path($oldFilePath));
        }

        // Redirect back with success message
        return redirect()->route('notice')->with('success', "সফলভাবে {$request->topic} নোটিশ আপডেট হয়েছে");
    }

    public function deleteAttestment($id)
    {
        $notice = NoticeModel::findOrFail($id);

        if ($notice->file_path && file_exists(public_path($notice->file_path))) {
            unlink(public_path($notice->file_path));
        }

        $notice->file_path = null;
        $notice->save();

        return redirect()->back()->with('success', 'ফাইল ডিলিট করা হয়েছে।');
    }
    public function delete($id)
    {
        $notice = NoticeModel::findOrFail($id);
        $name = $notice->topic; // Store page name for feedback
        $notice->delete(); // Delete the page
        return redirect()->back()->with('success', "'{$name}' নোটিশটি মুছে ফেলা হয়েছে।");
    }


    private function generateUniqueUrl($url, $excludeId = null)
    {
        $originalUrl = $url;
        $counter = 2;

        while (
            NoticeModel::where('page_url', $url)
            ->when($excludeId, function ($query) use ($excludeId) {
                return $query->where('id', '!=', $excludeId);
            })
            ->exists()
        ) {
            $url = "{$originalUrl}-{$counter}";
            $counter++;
        }

        return $url;
    }

    // In your Controller (e.g., OfficialsController)
    public function updateNoticeOrder(Request $request)
    {
        $orderedIds = $request->input('orderedIds'); // This is the list of IDs from the client-side

        // Loop through the ordered IDs and update the 'order' field
        foreach ($orderedIds as $index => $id) {
            $official = NoticeModel::find($id); // Find the official by ID
            if ($official) {
                $official->order = $index + 1; // Assuming 'order' is the field you want to update
                $official->save(); // Save the updated order
            }
        }

        return response()->json(['success' => true]);
    }
}
