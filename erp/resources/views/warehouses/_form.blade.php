<form method="POST" action="{{ $action }}" class="card shadow-sm" data-loading-form>
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <div class="card-body p-4">
        <div class="row g-3">
            <div class="col-md-4">
                <label for="warehouse_code" class="form-label">Warehouse code <span class="text-danger">*</span></label>
                <input id="warehouse_code" name="warehouse_code" value="{{ old('warehouse_code', $warehouse->warehouse_code) }}" class="form-control @error('warehouse_code') is-invalid @enderror" maxlength="24" required>
                @error('warehouse_code') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-8">
                <label for="warehouse_name" class="form-label">Warehouse name <span class="text-danger">*</span></label>
                <input id="warehouse_name" name="warehouse_name" value="{{ old('warehouse_name', $warehouse->warehouse_name) }}" class="form-control @error('warehouse_name') is-invalid @enderror" maxlength="160" required>
                @error('warehouse_name') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-4">
                <label for="warehouse_type" class="form-label">Warehouse type</label>
                <input id="warehouse_type" name="warehouse_type" value="{{ old('warehouse_type', $warehouse->warehouse_type) }}" class="form-control @error('warehouse_type') is-invalid @enderror" maxlength="32" placeholder="Main, Transit, Cold storage">
                @error('warehouse_type') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="branch_id" class="form-label">Branch <span class="text-danger">*</span></label>
                <select id="branch_id" name="branch_id" class="form-select @error('branch_id') is-invalid @enderror" required>
                    <option value="">Select a branch</option>
                    @foreach ($branches as $branch)
                        <option value="{{ $branch->id }}" @selected((string) old('branch_id', $warehouse->branch_id ?? request('branch_id') ?? $activeBranchId) === (string) $branch->id)>{{ $branch->branch_code }} · {{ $branch->branch_name }}</option>
                    @endforeach
                </select>
                @error('branch_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-6">
                <label for="warehouse_manager" class="form-label">Warehouse manager</label>
                <input id="warehouse_manager" name="warehouse_manager" value="{{ old('warehouse_manager', $warehouse->warehouse_manager) }}" class="form-control @error('warehouse_manager') is-invalid @enderror" maxlength="160">
                @error('warehouse_manager') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <label for="address" class="form-label">Address</label>
                <textarea id="address" name="address" rows="3" class="form-control @error('address') is-invalid @enderror">{{ old('address', $warehouse->address) }}</textarea>
                @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-12">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch">
                    <input id="is_active" name="is_active" value="1" type="checkbox" class="form-check-input" @checked(old('is_active', $warehouse->exists ? $warehouse->is_active : true))>
                    <label for="is_active" class="form-check-label">Warehouse is active</label>
                </div>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex justify-content-between">
        <x-ui.button :href="route('warehouses.index')" variant="outline-secondary">Cancel</x-ui.button>
        <x-ui.button type="submit" :loading="true">Save warehouse</x-ui.button>
    </div>
</form>
