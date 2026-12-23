<form method="POST" action="{{ $action }}" class="card shadow-sm" data-loading-form>
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-md-4">
                <label for="branch_code" class="form-label">Branch code <span class="text-danger">*</span></label>
                <input id="branch_code" name="branch_code" value="{{ old('branch_code', $branch->branch_code) }}" class="form-control @error('branch_code') is-invalid @enderror" maxlength="24" required>
                @error('branch_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8">
                <label for="branch_name" class="form-label">Branch name <span class="text-danger">*</span></label>
                <input id="branch_name" name="branch_name" value="{{ old('branch_name', $branch->branch_name) }}" class="form-control @error('branch_name') is-invalid @enderror" maxlength="160" required>
                @error('branch_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="branch_type" class="form-label">Branch type <span class="text-danger">*</span></label>
                <select id="branch_type" name="branch_type" class="form-select @error('branch_type') is-invalid @enderror" required>
                    @foreach (\App\Models\Branch::TYPES as $value => $label)
                        <option value="{{ $value }}" @selected(old('branch_type', $branch->branch_type ?: 'other') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('branch_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="branch_manager" class="form-label">Branch manager</label>
                <input id="branch_manager" name="branch_manager" value="{{ old('branch_manager', $branch->branch_manager) }}" class="form-control @error('branch_manager') is-invalid @enderror" maxlength="160">
                @error('branch_manager') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="contact_number" class="form-label">Contact number</label>
                <input id="contact_number" name="contact_number" value="{{ old('contact_number', $branch->contact_number) }}" class="form-control @error('contact_number') is-invalid @enderror" maxlength="40">
                @error('contact_number') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="email" class="form-label">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $branch->email) }}" class="form-control @error('email') is-invalid @enderror" maxlength="255">
                @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="opening_date" class="form-label">Opening date</label>
                <input id="opening_date" name="opening_date" type="date" value="{{ old('opening_date', $branch->opening_date?->format('Y-m-d')) }}" class="form-control @error('opening_date') is-invalid @enderror">
                @error('opening_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <label for="address" class="form-label">Address</label>
                <textarea id="address" name="address" rows="3" class="form-control @error('address') is-invalid @enderror">{{ old('address', $branch->address) }}</textarea>
                @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input id="is_active" name="is_active" value="1" type="checkbox" class="form-check-input" @checked(old('is_active', $branch->exists ? $branch->is_active : true))>
                    <label for="is_active" class="form-check-label">Branch is active</label>
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between">
        <x-ui.button :href="route('branches.index')" variant="outline-secondary">Cancel</x-ui.button>
        <x-ui.button type="submit" :loading="true">Save branch</x-ui.button>
    </div>
</form>
