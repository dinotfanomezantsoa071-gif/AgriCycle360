import json
import os
from pathlib import Path


class ModelRegistry:
    def __init__(self, root: Path):
        self.root = root
        self.root.mkdir(parents=True, exist_ok=True)
        self.registry_path = self.root / "registry.json"
        if not self.registry_path.exists():
            self.registry_path.write_text("[]", encoding="utf-8")

    def list_models(self) -> list[dict]:
        try:
            value = json.loads(self.registry_path.read_text(encoding="utf-8"))
            return value if isinstance(value, list) else []
        except (json.JSONDecodeError, FileNotFoundError):
            return []

    def register(self, record: dict) -> dict:
        records = self.list_models()
        record = dict(record)
        record["version"] = record.get("version") or len(records) + 1
        record["registered_at"] = record.get("registered_at")
        records.append(record)
        temp = self.registry_path.with_suffix(".tmp")
        temp.write_text(json.dumps(records, indent=2, ensure_ascii=False), encoding="utf-8")
        os.replace(temp, self.registry_path)
        return record

    def get(self, model_name: str) -> dict | None:
        matches = [item for item in self.list_models() if item.get("name") == model_name]
        return matches[-1] if matches else None

    def get_active(self, model_name: str) -> dict | None:
        matches = [item for item in self.list_models() if item.get("name") == model_name and item.get("status") == "active"]
        return matches[-1] if matches else None

    def activate(self, model_name: str, version: int) -> dict:
        records = self.list_models()
        target = None
        for record in records:
            if record.get("name") == model_name:
                record["status"] = "active" if record.get("version") == version else (
                    "retired" if record.get("status") == "active" else record.get("status")
                )
                if record.get("version") == version:
                    target = record
        if target is None:
            raise ValueError("model version not found")
        temp = self.registry_path.with_suffix(".tmp")
        temp.write_text(json.dumps(records, indent=2, ensure_ascii=False), encoding="utf-8")
        os.replace(temp, self.registry_path)
        return target

    def rollback(self, model_name: str) -> dict:
        matches = [item for item in self.list_models() if item.get("name") == model_name]
        candidates = sorted(matches, key=lambda item: item.get("version", 0))
        active = [item for item in candidates if item.get("status") == "active"]
        if active:
            active_index = candidates.index(active[-1])
        else:
            active_index = len(candidates)
        previous = candidates[active_index - 1] if active_index > 0 else None
        if previous is None:
            raise ValueError("no previous model version available")
        return self.activate(model_name, previous["version"])
