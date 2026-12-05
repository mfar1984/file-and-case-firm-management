{{--
    Version history / new-version upload for case documents.
    Open with: $dispatch('file-versions', { mode: 'history'|'upload', id, name })
--}}
<div x-data="{
        mode: null, file: {}, versions: [], loading: false, error: null,
        async open(detail) {
            this.file = detail; this.mode = detail.mode; this.error = null;
            if (this.mode === 'history') {
                this.loading = true; this.versions = [];
                try {
                    const res = await fetch(@js(url('/file-management')) + '/' + detail.id + '/versions', { headers: { 'Accept': 'application/json' } });
                    if (!res.ok) throw new Error();
                    this.versions = (await res.json()).versions;
                } catch (e) { this.error = 'Could not load the version history.'; }
                this.loading = false;
            }
        },
        close() { this.mode = null; },
     }"
     @file-versions.window="open($event.detail)" @keydown.escape.window="close()">
    <div class="modal-overlay" x-show="mode === 'history'" x-cloak @click.self="close()">
        <div class="modal-panel" style="max-width: 40rem">
            <div class="modal-header">
                <h3 class="modal-title"><span class="material-icons">history</span>Version history</h3>
                <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
            </div>
            <p class="text-xs text-gray-800 font-medium mb-3" x-text="file.name"></p>
            <p x-show="loading" class="text-xs text-gray-500">Loading...</p>
            <p x-show="error" class="text-xs text-red-600" x-text="error"></p>
            <div x-show="!loading && versions.length" class="border border-gray-200 rounded-sm overflow-x-auto">
                <table class="min-w-full">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-3 py-2 text-left text-[10px] text-gray-600">Version</th>
                            <th class="px-3 py-2 text-left text-[10px] text-gray-600">File</th>
                            <th class="px-3 py-2 text-left text-[10px] text-gray-600">Uploaded</th>
                            <th class="px-3 py-2 text-center text-[10px] text-gray-600"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="v in versions" :key="v.id">
                            <tr>
                                <td class="px-3 py-2 text-[11px] whitespace-nowrap">
                                    <span class="font-medium" x-text="'v' + v.version"></span>
                                    <span x-show="v.is_latest" class="ml-1 inline-block px-1.5 py-0.5 bg-green-100 text-green-800 text-[10px]" style="border-radius: 2px">current</span>
                                </td>
                                <td class="px-3 py-2 text-[11px]">
                                    <span x-text="v.file_name"></span> <span class="text-gray-400" x-text="'(' + v.size + ')'"></span>
                                    <div x-show="v.note" class="text-[10px] text-gray-500" x-text="v.note"></div>
                                </td>
                                <td class="px-3 py-2 text-[11px] whitespace-nowrap"><span x-text="v.uploaded_at"></span><div class="text-[10px] text-gray-500" x-text="v.uploaded_by || ''"></div></td>
                                <td class="px-3 py-2 text-center">
                                    <a x-show="v.download_url" :href="v.download_url" class="inline-flex p-1 bg-green-50 hover:bg-green-100 border border-green-100" title="Download" style="border-radius: 2px !important;"><span class="material-icons text-green-600 text-xs">download</span></a>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
            <div class="modal-footer">
                @can('upload-files')
                    <button type="button" class="btn btn-secondary" @click="mode = 'upload'">Upload new version</button>
                @endcan
                <button type="button" class="btn btn-primary" @click="close()">Close</button>
            </div>
        </div>
    </div>

    @can('upload-files')
        <div class="modal-overlay" x-show="mode === 'upload'" x-cloak @click.self="close()">
            <form method="POST" :action="@js(url('/file-management')) + '/' + file.id + '/version'" enctype="multipart/form-data" class="modal-panel">
                @csrf
                <div class="modal-header">
                    <h3 class="modal-title"><span class="material-icons">upload_file</span>Upload new version</h3>
                    <button type="button" class="modal-close" @click="close()" aria-label="Close"><span class="material-icons">close</span></button>
                </div>
                <p class="text-xs text-gray-800 font-medium mb-1" x-text="file.name"></p>
                <p class="text-[11px] text-gray-500 mb-3">The new file becomes the current version. Earlier versions are kept and can be downloaded from the history.</p>
                <div class="mb-3">
                    <label class="block text-xs font-medium text-gray-700 mb-1">File *</label>
                    <input type="file" name="file" required accept=".pdf,.doc,.docx,.jpg,.jpeg,.png,.zip,.rar" class="w-full text-xs">
                    <p class="text-[10px] text-gray-500 mt-1">PDF, Word, image or archive, up to 10 MB.</p>
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-700 mb-1">What changed?</label>
                    <input type="text" name="version_note" maxlength="255" placeholder="e.g. Amended after client's comments" class="w-full px-3 py-2 border border-gray-300 rounded-sm text-xs focus:outline-none focus:ring-2 focus:ring-blue-500">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" @click="close()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Upload</button>
                </div>
            </form>
        </div>
    @endcan
</div>
