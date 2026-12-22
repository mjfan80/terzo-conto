"""Crea uno ZIP WordPress dai file di distribuzione del checkout."""

import argparse
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile


ROOT = Path(__file__).resolve().parents[1]
SLUG = "terzoconto-rendiconto-ets"
REQUIRED_FILES = ("terzo-conto.php", "uninstall.php", "readme.txt", "LICENSE")
DIRECTORIES = {
    "includes": {".php"},
    "assets": {".css", ".js"},
    "languages": {".mo", ".po", ".pot", ".json", ".php"},
}


def distribution_files():
    for name in REQUIRED_FILES:
        yield ROOT / name

    for name, extensions in DIRECTORIES.items():
        directory = ROOT / name
        if directory.is_symlink():
            raise ValueError(f"Directory di distribuzione simbolica: {name}")
        if name != "languages" and not directory.is_dir():
            raise ValueError(f"Directory di distribuzione mancante: {name}")
        for path in sorted(directory.rglob("*")):
            relative = path.relative_to(directory)
            if (
                path.is_file()
                and path.suffix in extensions
                and all(not part.startswith(".") for part in relative.parts)
            ):
                yield path


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive", type=Path, help="Percorso di un nuovo file ZIP")
    args = parser.parse_args()
    files = list(distribution_files())
    for path in files:
        if not path.is_file() or path.is_symlink() or not path.resolve().is_relative_to(ROOT):
            parser.error(f"File di distribuzione non valido: {path.relative_to(ROOT)}")

    with ZipFile(args.archive, "x", ZIP_DEFLATED) as archive:
        for path in files:
            archive.write(path, f"{SLUG}/{path.relative_to(ROOT).as_posix()}")


if __name__ == "__main__":
    main()
