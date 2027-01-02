from .config import (
    PROJECT_ROOT,
    IGNORED_DIRECTORIES,
    SUPPORTED_EXTENSIONS
)

def scan_directory() -> list[files]:
    files = []
    for path in PROJECT_ROOT.rglob('*'):
        if any(part in IGNORED_DIRECTORIES for part in path.parts):
            continue
        if path.is_file() and path.suffix in SUPPORTED_EXTENSIONS:
            files.append(path)
    return files

if __name__ == '__main__':
    print("Why are you running this? ")
    print("Start the main app instead!")