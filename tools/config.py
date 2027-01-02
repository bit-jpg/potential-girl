from pathlib import Path

PROJECT_ROOT = Path(__file__).resolve().parent.parent
OUTPUT_DIR = PROJECT_ROOT / "docs" / "generated"


SUPPORTED_EXTENSIONS = {
    ".py",
    ".php",
}
IGNORED_EXTENTIONS = {}

SUPPORTED_SYNTAX = {'/*','*','*/'}
IGNORED_SYNTAX = {'/**'}

IGNORED_DIRECTORIES = {
    ".git",
    "tools",
}

EXPORT_AS = 'markdown'
OVERWRITE_EXISTING = True