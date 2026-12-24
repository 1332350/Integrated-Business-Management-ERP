@csrf
@if ($role->exists)
    @method('PUT')
@endif
<div class="card shadow-sm">
    <div class="card-body p-4">
        @if (isset($templates) && $templates->isNotEmpty())
            <div class="mb-3">
                <label for="template_id" class="form-label">Start from a template</label>
                <select id="template_id" name="template_id" class="form-select">
                    <option value="">Create a blank role</option>
                    @foreach ($templates as $template)
                        <option value="{{ $template->id }}" @selected(old('template_id') == $template->id)>
                            {{ $template->name }}{{ $template->category ? ' · '.$template->category : '' }}
                        </option>
                    @endforeach
                </select>
                <div class="form-text">Templates are starting points; tenant roles remain independently editable.</div>
            </div>
        @endif
        <div class="row g-3">
            <div class="col-md-6">
                <label for="name" class="form-label">Role name <span class="text-danger">*</span></label>
                <input id="name" name="name" value="{{ old('name', $role->name) }}" class="form-control @error('name') is-invalid @enderror" maxlength="120" required>
                @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-6">
                <label for="code" class="form-label">Role code <span class="text-danger">*</span></label>
                <input id="code" name="code" value="{{ old('code', $role->code) }}" class="form-control font-monospace @error('code') is-invalid @enderror" maxlength="120" pattern="[A-Za-z0-9_-]+" required>
                @error('code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-md-5">
                <label for="category" class="form-label">Category</label>
                <input id="category" name="category" value="{{ old('category', $role->category) }}" class="form-control" maxlength="80" placeholder="e.g. Finance">
            </div>
            <div class="col-12">
                <label for="description" class="form-label">Description</label>
                <textarea id="description" name="description" class="form-control" rows="3" maxlength="2000">{{ old('description', $role->description) }}</textarea>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="{{ route('roles.index') }}">Cancel</a>
        <x-ui.button type="submit" :loading="true">{{ $role->exists ? 'Save changes' : 'Create role' }}</x-ui.button>
    </div>
</div>
