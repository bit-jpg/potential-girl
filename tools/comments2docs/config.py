from pathlib import Path

LOGO = 'comments2docs'

PROJECT_ROOT = Path(__file__).resolve().parent.parent.parent
OUTPUT_DIR = PROJECT_ROOT / "docs" / "generated"

# Extension Rules
SUPPORTED_EXTENSIONS = {
    ".py",
    ".php",
}
IGNORED_EXTENTIONS = {}

# Syntax Rules
SUPPORTED_SYNTAX = {'/*','*','*/'}
IGNORED_SYNTAX = {'/**'}

# Directory Rules
IGNORED_DIRECTORIES = {
    ".git",
    "tools",
}

# Settings
EXPORT_AS = 'markdown'
OVERWRITE_EXISTING = True
IGNORE_SINGLE_LINE_COMMENTS = True
I_WANT_TO_BE_A_HACKER_SO_SLOW_DOWN_THE_OUTPUT_TO_MAKE_IT_COOL = False

if __name__ == '__main__':
    print("Why are you running the config file?")
    print("Are you insane?")