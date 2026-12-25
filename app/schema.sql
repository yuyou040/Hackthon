PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS stage_templates (
  stage_key TEXT PRIMARY KEY,
  name TEXT NOT NULL,
  subtitle TEXT NOT NULL DEFAULT '',
  seq INTEGER NOT NULL
);

CREATE TABLE IF NOT EXISTS node_templates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stage_key TEXT NOT NULL REFERENCES stage_templates(stage_key) ON DELETE CASCADE,
  seq INTEGER NOT NULL,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT ''
);

CREATE TABLE IF NOT EXISTS skills (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  name TEXT NOT NULL UNIQUE,
  description TEXT NOT NULL DEFAULT '',
  prompt TEXT NOT NULL,
  output_format TEXT NOT NULL DEFAULT 'markdown',
  template_name TEXT,
  template_content TEXT,
  produces TEXT NOT NULL DEFAULT '',
  requires_json TEXT NOT NULL DEFAULT '[]'
);

CREATE TABLE IF NOT EXISTS template_node_skills (
  template_node_id INTEGER NOT NULL REFERENCES node_templates(id) ON DELETE CASCADE,
  skill_id INTEGER NOT NULL REFERENCES skills(id) ON DELETE CASCADE,
  seq INTEGER NOT NULL DEFAULT 1,
  PRIMARY KEY (template_node_id, skill_id)
);

CREATE TABLE IF NOT EXISTS jobs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  scr_no TEXT NOT NULL UNIQUE,
  title TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT '进行中',
  current_stage_id INTEGER,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS job_stages (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  job_id INTEGER NOT NULL REFERENCES jobs(id) ON DELETE CASCADE,
  stage_key TEXT NOT NULL,
  name TEXT NOT NULL,
  subtitle TEXT NOT NULL DEFAULT '',
  seq INTEGER NOT NULL,
  status TEXT NOT NULL DEFAULT '未开始',
  UNIQUE (job_id, stage_key)
);

CREATE TABLE IF NOT EXISTS nodes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  stage_id INTEGER NOT NULL REFERENCES job_stages(id) ON DELETE CASCADE,
  seq INTEGER NOT NULL,
  name TEXT NOT NULL,
  description TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT '未开始',
  source TEXT NOT NULL DEFAULT 'template',
  confirmed_at TEXT,
  confirm_note TEXT
);

CREATE TABLE IF NOT EXISTS node_skills (
  node_id INTEGER NOT NULL REFERENCES nodes(id) ON DELETE CASCADE,
  skill_id INTEGER NOT NULL REFERENCES skills(id) ON DELETE CASCADE,
  seq INTEGER NOT NULL DEFAULT 1,
  PRIMARY KEY (node_id, skill_id)
);

CREATE TABLE IF NOT EXISTS artifacts (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  node_id INTEGER NOT NULL REFERENCES nodes(id) ON DELETE CASCADE,
  skill_id INTEGER NOT NULL REFERENCES skills(id) ON DELETE CASCADE,
  content TEXT NOT NULL DEFAULT '',
  status TEXT NOT NULL DEFAULT 'draft',
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL,
  UNIQUE (node_id, skill_id)
);

CREATE INDEX IF NOT EXISTS idx_stages_job ON job_stages(job_id, seq);
CREATE INDEX IF NOT EXISTS idx_nodes_stage ON nodes(stage_id, seq);
CREATE INDEX IF NOT EXISTS idx_artifacts_node ON artifacts(node_id);

-- 后台生成任务队列：点「运行 skill」只入队，真正的模型调用交给独立 CLI 进程，
-- 这样 php -S 不会在等模型时把整站冻住。
CREATE TABLE IF NOT EXISTS ai_tasks (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  node_id INTEGER NOT NULL REFERENCES nodes(id) ON DELETE CASCADE,
  skill_id INTEGER NOT NULL REFERENCES skills(id) ON DELETE CASCADE,
  status TEXT NOT NULL DEFAULT 'pending',
  chars INTEGER NOT NULL DEFAULT 0,
  error TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_ai_tasks_lookup ON ai_tasks(node_id, skill_id, id DESC);
