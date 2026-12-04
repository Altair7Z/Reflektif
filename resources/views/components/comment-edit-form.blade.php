@props([
    'comment',
])

@php
    $isEditErrorForThisComment = (string) old('comment_edit_id') === (string) $comment->id;
    $editBodyValue = $isEditErrorForThisComment ? old('body', $comment->body) : $comment->body;
@endphp

@can('update', $comment)
    <form id="edit-comment-form-{{ $comment->id }}"
        action="{{ route('comments.update', $comment) }}" method="POST"
        style="display: {{ $isEditErrorForThisComment ? 'block' : 'none' }};"
        class="mt-3 pt-3 border-top rf-border-divider">
        @csrf
        @method('PUT')
        <input type="hidden" name="comment_edit_id" value="{{ $comment->id }}">
        <label for="edit-comment-body-{{ $comment->id }}" class="visually-hidden">Edit komentar</label>
        <textarea id="edit-comment-body-{{ $comment->id }}" name="body" rows="2" maxlength="5000" required
            class="form-control rf-input mb-2">{{ $editBodyValue }}</textarea>
        @if ($isEditErrorForThisComment)
            @error('body')
                <div class="text-danger small mb-2">{{ $message }}</div>
            @enderror
        @endif
        <div class="d-flex justify-content-end gap-2">
            <button type="button" onclick="toggleEditComment({{ $comment->id }})"
                class="rf-btn-secondary py-1 px-3 small">Batal</button>
            <button type="submit" class="rf-btn-primary py-1 px-3 small">Simpan</button>
        </div>
    </form>
@endcan
