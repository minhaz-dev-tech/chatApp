<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MessageController extends Controller
{
    // get messages between auth user and receiver
    public function index(Request $request, $receiver_id)
    {
        // For demo: use request 'user_id' param if no auth
        $user_id = $request->user()?->id ?? (int) $request->query('user_id', 1);

        $messages = Message::where(function($q) use ($user_id, $receiver_id){
            $q->where('sender_id', $user_id)->where('receiver_id', $receiver_id);
        })->orWhere(function($q) use ($user_id, $receiver_id){
            $q->where('sender_id', $receiver_id)->where('receiver_id', $user_id);
        })->where('deleted', false)
          ->orderBy('created_at')
          ->get();

        // append file_url
        $messages->transform(function($m){
            $m->file_url = $m->file_url; // uses accessor
            return $m;
        });

        return response()->json($messages);
    }

    // store message with optional file
    public function store(Request $request)
    {
        $data = $request->validate([
            'sender_id' => 'required|integer',
            'receiver_id' => 'nullable|integer',
            'message' => 'nullable|string|max:5000',
            'file' => 'nullable|file|mimes:jpg,jpeg,png,gif,webp|max:5120', // max 5MB
        ]);

        $path = null;
        if ($request->hasFile('file')) {
            // store under public/messages
            $file = $request->file('file');
            $filename = Str::random(20) . '_' . time() . '.' . $file->getClientOriginalExtension();
            $path = $file->storeAs('messages', $filename, 'public');
        }

        $message = Message::create([
            'sender_id' => $data['sender_id'],
            'receiver_id' => $data['receiver_id'] ?? null,
            'message' => $data['message'] ?? null,
            'file_attachment' => $path,
        ]);

        // append file url
        $message->file_url = $message->file_url;

        // Optionally broadcast via event or return for Node to pick up
        return response()->json($message, 201);
    }

    // soft delete message (set deleted flag). Also remove file if requested.
    public function destroy(Request $request, $id)
    {
        $user_id = $request->user()?->id ?? (int) $request->input('user_id', 1);

        $message = Message::findOrFail($id);

        // authorize: only sender can delete (demo)
        if ($message->sender_id != $user_id) {
            return response()->json(['error' => 'Unauthorized'], 403);
        }

        // delete stored file optionally
        if ($message->file_attachment) {
            // physically delete file
            Storage::disk('public')->delete($message->file_attachment);
            $message->file_attachment = null;
        }

        // mark deleted
        $message->deleted = true;
        $message->save();

        // return id for frontend
        return response()->json(['id' => $message->id]);
    }
}
