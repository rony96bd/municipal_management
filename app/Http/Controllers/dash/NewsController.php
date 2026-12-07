<?php

namespace App\Http\Controllers\dash;

use App\Http\Controllers\Controller;
use App\Models\news\NewsModel;
use Illuminate\Http\Request;

class NewsController extends Controller
{
    public function index()
    {
        $page_title = "নিউজ";
        $notices = NewsModel::orderBy('order', 'asc')->get();
        return view('dashboard.news.news', compact('page_title', 'notices'));
    }

    public function createnews()
    {
        $page_title = "নিউজ যুক্ত করুন";
        return view('dashboard.news.create-news', compact('page_title'));
    }

    public function store(Request $request)
    {
        // Validate the form input
        $validatedData = $request->validate([
            'topic' => 'required|string|max:255',
            'description' => 'nullable|string', // Description can be null
            'file_upload' => 'nullable|mimes:pdf,doc,docx,csv,xls,xlsx|max:2048', // File can be null
            'page_url' => 'required',
        ]);

        // Handle file upload if present
        $filePath = null;
        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $fileName = time() . '_' . \App\Support\UploadName::filename($file, \App\Support\UploadName::DOCUMENTS); // Generate unique file name
            $file->move(public_path('attestments'), $fileName); // Save to public/attestments
            $filePath = 'attestments/' . $fileName; // Save relative path for database
        }
        $page_url = $this->generateUniqueUrl($request->page_url);
        $optimizer = new \App\Services\ImageOptimizer();
        // Save form data to the database
        $official = new NewsModel();
        $official->topic = $validatedData['topic'];
        $official->description = $optimizer->optimizeHtmlContent($validatedData['description'] ?? null); // Save null if not provided
        $official->file_path = $filePath; // Save the file path or null if no file uploaded
        $official->page_url =  $page_url;
        $official->save();

        // Redirect back with success message
        return redirect()->route('news')->with('success', "সফলভাবে '{$request->topic}' নিউজ যুক্ত হয়েছে");
    }

    public function edit($id)
    {
        $page_title = 'নেউজ সম্পাদনা করুন';
        $page = NewsModel::findOrFail($id);
        return view('dashboard.news.create-news', compact('page_title', 'page'));
    }
    public function update(Request $request, $id)
    {
        $notice = NewsModel::findOrFail($id);
        // Validate the form input
        $validatedData = $request->validate([
            'topic' => 'required|string|max:255',
            'description' => 'nullable|string', // Description can be null
            'file_upload' => 'nullable|mimes:pdf,doc,docx,csv,xls,xlsx|max:2048', // File can be null
            'page_url' => 'required',
        ]);

        // Handle file upload if present
        $filePath = null;
        if ($request->hasFile('file_upload')) {
            $file = $request->file('file_upload');
            $fileName = time() . '_' . \App\Support\UploadName::filename($file, \App\Support\UploadName::DOCUMENTS); // Generate unique file name
            $file->move(public_path('attestments'), $fileName); // Save to public/attestments
            $filePath = 'attestments/' . $fileName; // Save relative path for database
        }
        // Get the original page_url from the request
        $pageUrl = $request->page_url;

        // Check if the page_url exists for any other representative, excluding the current one
        $existingRepresentative = NewsModel::where('page_url', $pageUrl)
            ->where('id', '!=', $id) // Exclude the current representative's ID
            ->first();

        if ($existingRepresentative) {
            // If the page_url exists for another representative, append a counter
            $originalUrl = $pageUrl;
            $counter = 1;

            // Find a unique page_url by appending a counter
            while (NewsModel::where('page_url', $pageUrl)->exists()) {
                $pageUrl = $originalUrl . '-' . $counter;
                $counter++;
            }
        }
        // Save form data to the database
        $optimizer = new \App\Services\ImageOptimizer();
        $notice->topic = $validatedData['topic'];
        $notice->description = $optimizer->optimizeHtmlContent($validatedData['description'] ?? null); // Save null if not provided
        $notice->file_path = $filePath; // Save the file path or null if no file uploaded
        $notice->page_url =  $pageUrl;
        $notice->save();

        // Redirect back with success message
        return redirect()->route('news')->with('success', "সফলভাবে {$request->topic} নিউজ আপডেট হয়েছে");
    }

    public function deleteAttestment($id)
    {
        $notice = NewsModel::findOrFail($id);

        if ($notice->file_path && file_exists(public_path($notice->file_path))) {
            unlink(public_path($notice->file_path));
        }

        $notice->file_path = null;
        $notice->save();

        return redirect()->back()->with('success', 'ফাইল ডিলিট করা হয়েছে।');
    }

    public function destroy($id)
    {
        // Find the news by its ID
        $news = NewsModel::findOrFail($id);

        // Store the topic name for feedback
        $name = $news->topic;

        // Delete the news item
        $news->delete();

        // Redirect back with a success message
        return redirect()->back()->with('success', "'{$name}' নিউজটি মুছে ফেলা হয়েছে।");
    }



    private function generateUniqueUrl($url, $excludeId = null)
    {
        $originalUrl = $url;
        $counter = 2;

        while (
            NewsModel::where('page_url', $url)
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
    public function updateNewsOrder(Request $request)
    {
        $orderedIds = $request->input('orderedIds'); // This is the list of IDs from the client-side

        // Loop through the ordered IDs and update the 'order' field
        foreach ($orderedIds as $index => $id) {
            $official = NewsModel::find($id); // Find the official by ID
            if ($official) {
                $official->order = $index + 1; // Assuming 'order' is the field you want to update
                $official->save(); // Save the updated order
            }
        }

        return response()->json(['success' => true]);
    }
}
