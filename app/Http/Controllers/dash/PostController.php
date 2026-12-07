<?php

namespace App\Http\Controllers\dash;

use App\Http\Controllers\Controller;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\File;

class PostController extends Controller
{
    public function index()
    {
        $page_title = 'পোস্ট সমূহ';
        $posts = Post::orderBy('created_at', 'desc')->get();

        return view('dashboard.posts.index', compact('page_title', 'posts'));
    }

    public function create()
    {
        $page_title = 'নতুন পোস্ট লিখুন';

        return view('dashboard.posts.create', compact('page_title'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:15360',
            'images_order' => 'nullable|string',
            'attachment' => 'nullable|mimes:pdf|max:15360',
        ]);

        // অটো-জেনারেটেড ইউনিক page_url (slug)
        $baseSlug = Str::slug($validated['title'] ?? 'post');
        $pageUrl = $this->generateUniqueSlug($baseSlug);

        // অ্যাটাচমেন্ট (PDF) থাকলে আপলোড করি
        $attachmentPath = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $fileName = time() . '_' . \App\Support\UploadName::filename($file, ['pdf']);
            $targetDir = $this->publicUploadPath('attestments');
            $file->move($targetDir, $fileName);
            $attachmentPath = 'attestments/' . $fileName;
        }

        $cleanContent = $this->sanitizeContent($validated['content'] ?? null);

        // প্রথমে পোস্ট তৈরি করি (main image_path এখন খালি রাখছি বা প্রথম ছবিটি সেট করব)
        $post = Post::create([
            'title' => $validated['title'],
            'content' => $cleanContent,
            'image_path' => null,
            'attachment_path' => $attachmentPath,
            'page_url' => $pageUrl,
        ]);

        // একাধিক ছবি আপলোড
        if ($request->hasFile('images')) {
            $order = 1;
            $files = $request->file('images');
            $files = $this->sortFilesByOrder($files, $request->input('images_order'));
            $optimizer = new \App\Services\ImageOptimizer();

            foreach ($files as $image) {
                if (!$image->isValid()) {
                    continue;
                }
                $fileName = time() . '_' . \App\Support\UploadName::filename($image, \App\Support\UploadName::IMAGES);
                $targetDir = $this->publicUploadPath('uploads/posts');
                $targetPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;
                $optimizer->optimizeUploadedFile($image, $targetPath);
                $imagePath = 'uploads/posts/' . $fileName;

                // প্রথম ছবিটাকে main image হিসেবে রাখি
                if ($order === 1) {
                    $post->image_path = $imagePath;
                    $post->save();
                }

                $post->images()->create([
                    'image_path' => $imagePath,
                    'order' => $order,
                ]);

                $order++;
            }
        }

        return redirect()->route('posts.index')->with('success', 'পোস্ট প্রকাশ করা হয়েছে।');
    }

    public function edit($id)
    {
        $post = Post::findOrFail($id);
        $page_title = 'পোস্ট সম্পাদনা করুন';

        return view('dashboard.posts.create', compact('page_title', 'post'));
    }

    public function update(Request $request, $id)
    {
        $post = Post::findOrFail($id);

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'images.*' => 'nullable|image|mimes:jpeg,png,jpg,gif,webp|max:15360',
            'images_order' => 'nullable|string',
            'attachment' => 'nullable|mimes:pdf|max:15360',
        ]);
        $post->title = $validated['title'];
        $post->content = $this->sanitizeContent($validated['content'] ?? null);

        // যদি আগে page_url না থাকে বা ফাঁকা থাকে, তাহলে অটো-জেনারেট করি
        if (!$post->page_url) {
            $baseSlug = Str::slug($validated['title'] ?? 'post');
            $post->page_url = $this->generateUniqueSlug($baseSlug, $post->id);
        }

        // নতুন অ্যাটাচমেন্ট (PDF) দিলে আপডেট করি
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $fileName = time() . '_' . \App\Support\UploadName::filename($file, ['pdf']);
            $targetDir = $this->publicUploadPath('attestments');
            $file->move($targetDir, $fileName);
            $post->attachment_path = 'attestments/' . $fileName;
        }

        $post->save();

        // নতুন যেসব ছবি দেয়া হবে সেগুলো আগেরগুলোর পর থেকে যোগ করব
        if ($request->hasFile('images')) {
            $lastOrder = $post->images()->max('order') ?? 0;
            $order = $lastOrder + 1;

            $files = $request->file('images');
            $files = $this->sortFilesByOrder($files, $request->input('images_order'));
            $optimizer = new \App\Services\ImageOptimizer();

            foreach ($files as $image) {
                if (!$image->isValid()) {
                    continue;
                }
                $fileName = time() . '_' . \App\Support\UploadName::filename($image, \App\Support\UploadName::IMAGES);
                $targetDir = $this->publicUploadPath('uploads/posts');
                $targetPath = $targetDir . DIRECTORY_SEPARATOR . $fileName;
                $optimizer->optimizeUploadedFile($image, $targetPath);
                $imagePath = 'uploads/posts/' . $fileName;

                // যদি main image না থাকে তবে প্রথম নতুন ছবিটাই main image হিসেবে সেট করি
                if (!$post->image_path) {
                    $post->image_path = $imagePath;
                    $post->save();
                }

                $post->images()->create([
                    'image_path' => $imagePath,
                    'order' => $order,
                ]);

                $order++;
            }
        }

        return redirect()->route('posts.index')->with('success', 'পোস্ট আপডেট করা হয়েছে।');
    }

    public function destroy($id)
    {
        $post = Post::findOrFail($id);

        $title = $post->title;
        $post->delete();

        return redirect()->back()->with('success', "'{$title}' পোস্টটি মুছে ফেলা হয়েছে।");
    }

    private function generateUniqueSlug(string $baseSlug, ?int $excludeId = null): string
    {
        $slug = $baseSlug ?: 'post';
        $originalSlug = $slug;
        $counter = 2;

        while (
            Post::where('page_url', $slug)
                ->when($excludeId, function ($query) use ($excludeId) {
                    return $query->where('id', '!=', $excludeId);
                })
                ->exists()
        ) {
            $slug = "{$originalSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    /**
     * নতুন আপলোডকৃত ফাইলগুলোর অর্ডার ফর্ম থেকে আসা images_order অনুযায়ী সাজানো
     */
    private function sortFilesByOrder(array $files, ?string $orderString): array
    {
        if (!$orderString || empty($files)) {
            return $files;
        }

        $orderNames = array_values(array_filter(explode(',', $orderString)));
        if (empty($orderNames)) {
            return $files;
        }

        usort($files, function ($a, $b) use ($orderNames) {
            $nameA = $a->getClientOriginalName();
            $nameB = $b->getClientOriginalName();

            $posA = array_search($nameA, $orderNames, true);
            $posB = array_search($nameB, $orderNames, true);

            $posA = $posA === false ? PHP_INT_MAX : $posA;
            $posB = $posB === false ? PHP_INT_MAX : $posB;

            return $posA <=> $posB;
        });

        return $files;
    }

    /**
     * public_html-এ আপলোড সংরক্ষণ করার জন্য ফোল্ডার রেজল্ভ করে (লোকালেও কাজ করবে)
     */
    private function publicUploadPath(string $subDir): string
    {
        // প্রথম পছন্দ: .env থেকে এক্সপ্লিসিট রুট, যেমন /home/USER/public_html
        $root = env('UPLOAD_PUBLIC_ROOT');
        if ($root) {
            $root = rtrim($root, '/\\');
        } else {
            // দ্বিতীয় পছন্দ: প্রজেক্টের উপরের লেভেলে public_html চেষ্টা করা
            $probe = base_path('../public_html');
            $root = is_dir($probe) ? $probe : public_path(); // লোকালে public/ এ fallback
        }

        $dir = rtrim($root, '/\\') . DIRECTORY_SEPARATOR . trim($subDir, '/\\');

        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * পোস্ট কনটেন্ট থেকে HTML ট্যাগ সরিয়ে নিরাপদ টেক্সট রাখে
     */
    private function sanitizeContent(?string $text): ?string
    {
        if (!$text) {
            return null;
        }
        $clean = trim(strip_tags($text));
        return $clean === '' ? null : $clean;
    }
}


