@extends('layouts.admin')

@section('title', $vacancy->exists ? 'Edit vacancy' : 'Create vacancy')

@section('content')
<main class="ph-main">
    <div style="max-width:860px;width:100%;display:flex;flex-direction:column;gap:20px">
        {{-- Header --}}
        <header class="ph-header">
            <div class="ph-header-title">
                <div class="ph-crumb">
                    <a href="{{ route('admin.careers.vacancies.index') }}" style="color:#17603F;font-weight:600">Careers vacancies</a>
                    <span> / {{ $vacancy->exists ? 'Edit vacancy' : 'Create vacancy' }}</span>
                </div>
                <h1 class="ph-h1">{{ $vacancy->exists ? 'Edit vacancy' : 'Create vacancy' }}</h1>
                <div class="ph-sub">Published vacancies appear on the public careers page.</div>
            </div>
            <a href="{{ route('admin.careers.vacancies.index') }}" class="ph-btn ph-btn-secondary">
                &larr; Careers vacancies
            </a>
        </header>

        @if($errors->any())
            <div style="padding:14px 16px;border-radius:10px;background:#FDECEA;border:1px solid #F7C7C3;color:#9B1C12;font-size:13px" role="alert">
                <div style="font-weight:700;margin-bottom:4px">Please fix the following errors:</div>
                <ul style="margin:0;padding-left:18px">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form
            method="POST"
            action="{{ $vacancy->exists ? route('admin.careers.vacancies.update', $vacancy) : route('admin.careers.vacancies.store') }}"
            class="card"
            style="padding:24px;display:flex;flex-direction:column;gap:18px"
        >
            @csrf
            @if($vacancy->exists)
                @method('PUT')
            @endif

            <div class="f">
                <label for="vacancy-title">Job title <span style="color:#B42318" aria-hidden="true">*</span></label>
                <input
                    id="vacancy-title"
                    name="title"
                    required
                    maxlength="150"
                    value="{{ old('title', $vacancy->title) }}"
                    class="inp"
                    autocomplete="off"
                    @error('title') aria-invalid="true" @enderror
                >
                @error('title')<div class="err">{{ $message }}</div>@enderror
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
                <div class="f">
                    <label for="vacancy-position">Position <span style="color:#B42318" aria-hidden="true">*</span></label>
                    <select id="vacancy-position" name="position_type" required class="inp sel" @error('position_type') aria-invalid="true" @enderror>
                        <option value="seller" @selected(old('position_type', $vacancy->position_type) === 'seller')>Seller / Sales Associate</option>
                        <option value="manager" @selected(old('position_type', $vacancy->position_type) === 'manager')>Branch Manager</option>
                    </select>
                </div>

                <div class="f">
                    <label for="vacancy-status">Status <span style="color:#B42318" aria-hidden="true">*</span></label>
                    <select id="vacancy-status" name="status" required class="inp sel" @error('status') aria-invalid="true" @enderror>
                        @foreach(['draft', 'published', 'closed', 'archived'] as $status)
                            <option value="{{ $status }}" @selected(old('status', $vacancy->status) === $status)>{{ ucfirst($status) }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="f">
                    <label for="vacancy-openings">Number of openings <span style="color:#B42318" aria-hidden="true">*</span></label>
                    <input
                        id="vacancy-openings"
                        name="openings"
                        type="number"
                        min="1"
                        max="999"
                        required
                        value="{{ old('openings', $vacancy->openings ?: 1) }}"
                        class="inp"
                    >
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px">
                <div class="f">
                    <label for="vacancy-employment-type">Employment type</label>
                    <input
                        id="vacancy-employment-type"
                        name="employment_type"
                        maxlength="60"
                        value="{{ old('employment_type', $vacancy->employment_type) }}"
                        placeholder="e.g. Full-time (if applicable)"
                        class="inp"
                    >
                </div>

                <div class="f">
                    <label for="vacancy-deadline">Application deadline</label>
                    <input
                        id="vacancy-deadline"
                        name="application_deadline"
                        type="date"
                        value="{{ old('application_deadline', $vacancy->application_deadline?->format('Y-m-d')) }}"
                        class="inp"
                    >
                </div>
            </div>

            <div class="f">
                <label for="vacancy-summary">News-style summary <span style="color:#B42318" aria-hidden="true">*</span></label>
                <textarea
                    id="vacancy-summary"
                    name="summary"
                    required
                    maxlength="500"
                    rows="2"
                    class="inp"
                    style="min-height:76px"
                    @error('summary') aria-invalid="true" @enderror
                >{{ old('summary', $vacancy->summary) }}</textarea>
            </div>

            <div class="f">
                <label for="vacancy-description">Job description <span style="color:#B42318" aria-hidden="true">*</span></label>
                <textarea
                    id="vacancy-description"
                    name="description"
                    required
                    maxlength="20000"
                    rows="6"
                    class="inp"
                    placeholder="Responsibilities, role overview, and how candidates can apply"
                    @error('description') aria-invalid="true" @enderror
                >{{ old('description', $vacancy->description) }}</textarea>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px">
                <div class="f">
                    <label for="vacancy-responsibilities">Responsibilities</label>
                    <textarea
                        id="vacancy-responsibilities"
                        name="responsibilities"
                        maxlength="20000"
                        rows="5"
                        class="inp"
                    >{{ old('responsibilities', $vacancy->responsibilities) }}</textarea>
                </div>

                <div class="f">
                    <label for="vacancy-requirements">Requirements</label>
                    <textarea
                        id="vacancy-requirements"
                        name="requirements"
                        maxlength="20000"
                        rows="5"
                        class="inp"
                    >{{ old('requirements', $vacancy->requirements) }}</textarea>
                </div>
            </div>

            <fieldset style="border:1px solid #E3E7E4;border-radius:10px;padding:16px;margin:0;background:#FAFBFA">
                <legend style="font-size:12px;font-weight:600;color:#3B4540;padding:0 6px">Branch options</legend>
                <div style="font-size:12.5px;color:#5B6460;margin-bottom:12px">
                    Candidates may express a preference from these locations. Admin chooses the final branch in any offer.
                </div>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:10px">
                    @foreach($branches as $branch)
                        <label style="display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;border:1px solid #D3D9D5;background:#fff;font-size:13.5px;font-weight:500;cursor:pointer">
                            <input
                                type="checkbox"
                                name="branch_ids[]"
                                value="{{ $branch->id }}"
                                @checked(in_array($branch->id, old('branch_ids', $vacancy->branches->modelKeys()), false))
                                style="accent-color:#17603F;width:16px;height:16px"
                            >
                            <span>{{ $branch->name }}</span>
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;border-top:1px solid #E3E7E4;padding-top:16px">
                <a href="{{ route('admin.careers.vacancies.index') }}" class="ph-btn ph-btn-secondary">Cancel</a>
                <button type="submit" class="ph-btn ph-btn-primary">Save vacancy</button>
            </div>
        </form>
    </div>
</main>
@endsection
