document.addEventListener('DOMContentLoaded', function() {
    const uploadArea = document.getElementById('wc-stl-upload-area');
    const fileInput = document.getElementById('wc-stl-file-input');
    const fileList = document.getElementById('wc-stl-file-list');
    const postId = document.getElementById('wc-stl-post-id').value;
    const nonce = document.getElementById('wc-stl-upload-nonce').value;
    const folderUrlInput = document.getElementById('wc_stl_preview_folder_url');

    if (!uploadArea) return;

    // Load existing files
    loadFiles();

    // Drag & Drop events
    ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(eventName => {
        uploadArea.addEventListener(eventName, preventDefaults, false);
    });

    function preventDefaults(e) {
        e.preventDefault();
        e.stopPropagation();
    }

    ['dragenter', 'dragover'].forEach(eventName => {
        uploadArea.addEventListener(eventName, () => uploadArea.classList.add('highlight'), false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        uploadArea.addEventListener(eventName, () => uploadArea.classList.remove('highlight'), false);
    });

    uploadArea.addEventListener('drop', handleDrop, false);
    
    // Click to upload
    uploadArea.addEventListener('click', () => fileInput.click());
    fileInput.addEventListener('change', function() {
        handleFiles(this.files);
    });

    function handleDrop(e) {
        const dt = e.dataTransfer;
        const files = dt.files;
        handleFiles(files);
    }

    function handleFiles(files) {
        const filesArray = [...files];
        filesArray.forEach(uploadFile);
    }

    function uploadFile(file) {
        if (!file.name.toLowerCase().endsWith('.stl')) {
            alert('Only .stl files are allowed: ' + file.name);
            return;
        }

        const formData = new FormData();
        formData.append('action', 'wc_stl_upload_file');
        formData.append('nonce', nonce);
        formData.append('post_id', postId);
        formData.append('file', file);

        const li = document.createElement('li');
        li.innerHTML = `<strong>${file.name}</strong> - Uploading...`;
        fileList.appendChild(li);

        fetch(ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                // Update folder URL field automatically if it's empty or we want to force it
                if (folderUrlInput) {
                    const urlPath = data.data.url.substring(0, data.data.url.lastIndexOf('/') + 1);
                    folderUrlInput.value = urlPath;
                }
                loadFiles(); // reload list
            } else {
                li.innerHTML = `<strong>${file.name}</strong> - <span style="color:red;">Error: ${data.data}</span>`;
            }
        })
        .catch(error => {
            li.innerHTML = `<strong>${file.name}</strong> - <span style="color:red;">Upload failed</span>`;
        });
    }

    function loadFiles() {
        const formData = new FormData();
        formData.append('action', 'wc_stl_list_files');
        formData.append('nonce', nonce);
        formData.append('post_id', postId);

        fetch(ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                fileList.innerHTML = '';
                const files = data.data.files;
                files.forEach(f => {
                    const li = document.createElement('li');
                    li.innerHTML = `<strong>${f.filename}</strong> (${f.size}) <button type="button" class="button button-small wc-stl-delete-btn" data-filename="${f.filename}">Löschen</button>`;
                    fileList.appendChild(li);
                });

                // Attach delete events
                document.querySelectorAll('.wc-stl-delete-btn').forEach(btn => {
                    btn.addEventListener('click', function(e) {
                        e.stopPropagation();
                        deleteFile(this.dataset.filename);
                    });
                });
            }
        });
    }

    function deleteFile(filename) {
        if (!confirm('Are you sure you want to delete ' + filename + '?')) return;

        const formData = new FormData();
        formData.append('action', 'wc_stl_delete_file');
        formData.append('nonce', nonce);
        formData.append('post_id', postId);
        formData.append('filename', filename);

        fetch(ajaxurl, {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                loadFiles();
            } else {
                alert('Error deleting file: ' + data.data);
            }
        });
    }
});
