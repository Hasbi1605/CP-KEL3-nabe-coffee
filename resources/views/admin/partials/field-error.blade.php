{{--
    Pesan error yang menempel tepat di bawah field (Issue #67).
    Parameter:
      - $errorKey : nama field di validator, boleh wildcard (mis. 'tags.*')
      - $errorId  : id elemen pesan, dirujuk lewat aria-describedby pada field
--}}
@error($errorKey)
    <p id="{{ $errorId }}" class="mt-1.5 flex items-center gap-1.5 text-[12px] font-medium text-red">
        <svg class="h-3.5 w-3.5 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
            <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7 4a1 1 0 11-2 0 1 1 0 012 0zm-1-9a1 1 0 00-1 1v4a1 1 0 102 0V6a1 1 0 00-1-1z" clip-rule="evenodd" />
        </svg>
        <span>{{ $message }}</span>
    </p>
@enderror
