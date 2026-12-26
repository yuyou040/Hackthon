# AI 任务流程助手（PHP 版）

SCR 作业全生命周期编排的可运行骨架：一个 SCR 番号就是一个作业容器，固定六个大阶段，阶段内有可增删的节点链，节点绑定 skill 产出内容，人工确认后流向下游。

这是 `F:\Hackathon`（Next.js 15 + Fluent UI + `node:sqlite`）那套的 **PHP 重写版**：功能与业务规则一一对应，技术栈换成零依赖的原生 PHP 8 + PDO SQLite + 服务端渲染。

## 技术栈

- PHP 8.3（PDO SQLite），无框架、无 Composer 依赖
- SQLite 存库，PDO 预处理语句 + 事务
- 服务端渲染视图（`views/`），无构建步骤，无前端框架
- 手写 CSS（`public/assets/app.css`），但**颜色、圆角、字号、阴影全部取自 Fluent UI v9 的 `teamsLightTheme` / `teamsDarkTheme`**，见下节

## 快速开始

```bat
serve.cmd            :: 默认 http://127.0.0.1:8090
serve.cmd 8091       :: 换端口
```

等价的手工命令（在项目根目录）：

```bat
php -c php.ini -S 127.0.0.1:8090 -t public public\router.php
```

首次打开会自动创建 `data/app.db`、建表、写入五阶段模板、4 个 skill、13 个节点模板，以及一笔示例作业 `SCR-2026-0001`（进度 1/5，当前阶段 FD）。

首次运行 `serve.cmd` 会自动从 `php.ini.example` 复制出 `php.ini`，**然后你需要把里面的 `extension_dir` 改成自己机器上 PHP 的 ext 目录**（`php.ini` 已被 `.gitignore` 忽略，不会带着别人的本机路径进仓库）。

> `php.ini` 只用来加载 `pdo_sqlite` 等扩展，不改动系统全局配置。查 ext 目录：`php -i | findstr extension_dir`。

### 环境变量

支持系统环境变量，或在项目根建 `.env.local`（参考 `.env.example`）：

| 变量 | 必填 | 说明 |
| --- | --- | --- |
| `AI_PROVIDER` | 否 | `openai`（默认）走 `{base}/chat/completions`；`ollama` 走原生 `{base}/api/chat` 并显式 `think:false` |
| `AI_API_KEY` | 否 | 接口 key。**留空即进入 mock 模式**；用 Ollama 时填任意非空值 |
| `AI_BASE_URL` | 否 | 接口地址。openai 默认 `https://api.openai.com/v1`；ollama 填 `http://host:11434`（误写 `/v1` 也能识别） |
| `AI_MODEL` | 否 | 模型名，默认 `gpt-4o-mini` |
| `AI_MAX_TOKENS` | 否 | 单次生成 token 上限，默认 `2048` |
| `AI_MAX_CHARS` | 否 | 输出字数上限，默认 `0`（不限）。设了就同时收紧 `num_predict`，能明显缩短等待 |
| `AI_TIMEOUT` | 否 | 单次调用超时秒数，默认 `300` |
| `AI_KEEP_ALIVE` | 否 | 仅 Ollama：模型驻留时长，默认 `30m`，避免默认 5 分钟卸载后的冷启动 |
| `AI_NUM_CTX` | 否 | 仅 Ollama：上下文窗口，默认 `8192`；小于 prompt 长度时 Ollama 会静默截断输入 |
| `DATABASE_PATH` | 否 | SQLite 文件路径，默认 `data/app.db` |

- 未配置 `AI_API_KEY` 时页面右上角显示「Mock 模式」，点「运行 skill」生成本地占位产物，编辑 / 保存 / 提交 / 人工通过 / 阶段推进全流程都能点通。
- 配置 key 后同一按钮调用真实模型；调用失败会把错误放进页首提示条，不影响手工编辑产物。

### 接入 Ollama（本地 / 局域网）

```bat
:: .env.local
AI_PROVIDER=ollama
AI_BASE_URL=http://192.168.0.101:11434
AI_API_KEY=ollama
AI_MODEL=qwen3:8b
AI_MAX_TOKENS=2048
```

`AI_PROVIDER=ollama` 时改用 Ollama 原生 `/api/chat` 并带 `think:false`。这不是多此一举：qwen3 这类思考模型走 OpenAI 兼容层时，思考过程和正文共用同一份 token 预算，预算不够时 `content` 会整段为空、内容全落在 `reasoning` 字段里，直接接 `/chat/completions` 就会报「模型返回内容为空」。关掉思考后同一个问题从 6.9s 降到 0.4s。

实测（`qwen3:8b` @ 192.168.0.101:11434）：CT 用例设计 skill 生成 2435 字，耗时 23.5s。

#### 这台机器的速度上限

测下来瓶颈不在网络也不在并发——3 个并发短请求 2.1s 全部完成，不排队。真正的限制是**这台机器只有 57–68 tok/s**，而一次 CT 用例设计要吐 1500–1600 token，所以 25 秒左右是物理下限。

| 跑法 | 耗时 | 输出 |
| --- | --- | --- |
| `num_predict=2048`、不限期 | 28.0s | 2447 字 |
| 提示限长 1500 字 + `num_predict≈1200` | 8.5–13.7s | 930–2865 字 |

注意 8B 模型对「控制在 1500 字以内」这种指令服从性一般，经常照样写 2800 字，实际是靠 `num_predict` 硬截断收敛的。想更短就把 `AI_MAX_CHARS` 继续往下调，代价是内容变薄。

### 接入千帆（ERNIE）

千帆 ModelBuilder 提供 OpenAI 兼容接口，`AI_PROVIDER` 保持 `openai` 即可：

```bat
:: .env.local
AI_PROVIDER=openai
AI_BASE_URL=https://qianfan.baidubce.com/v2
AI_API_KEY=bce-v3/ALTAK-你的key
AI_MODEL=ernie-5.5-flash-preview
AI_MAX_TOKENS=4096
```

两个坑：

1. **`AI_MAX_TOKENS` 要给足。** ERNIE 5.5 Flash 的 reasoning 是常开的，返回值里除 `content` 还有 `reasoning_content`，思考 token 计入 `completion_tokens`。预算给小了，正文会被思考挤掉。
2. **HTTPS 需要 CA 证书。** PHP 的 curl 不读 Windows 系统证书库，不配就报 `unable to get local issuer certificate`。项目自带 `certs/cacert.pem`（来自 curl.se），`Ai.php` 检测到该文件就自动挂 `CURLOPT_CAINFO`，不用改 `php.ini`。

实测（`ernie-5.5-flash-preview`）：CT 用例设计 2953 字 / 15.8s，比局域网 `qwen3:8b` 的 2435 字 / 23.5s 更快且更完整。

## 配色与 Fluent 的对齐方式

`public/assets/tokens.css` 不是手写的，是从原版依赖里直接导出的 Fluent token 表：

```bat
:: 在原版目录（有 node_modules 的地方）执行，产出 459 个 CSS 变量
node -e "const fs=require('fs'),R=require('@fluentui/react-components'),L=R.teamsLightTheme,D=R.teamsDarkTheme,k=Object.keys(L).sort(),p=t=>k.map(x=>'  --fluent-'+x+': '+t[x]+';').join('\n');fs.writeFileSync('fluent_tokens.css',':root {\n'+p(L)+'\n}\n\nhtml[data-theme=\'dark\'] {\n'+p(D)+'\n}\n')"
```

所以 `--fluent-colorBrandBackground`、`--fluent-shadow2`、`--fluent-fontSizeBase300` 这些值与 Next.js 版 `tokens.xxx` 完全一致；`app.css` 里的语义变量（`--bg`、`--surface`、`--brand`…）再指向它们，深色主题只需切换 `html[data-theme]`，不用维护第二套色值。

组件尺寸也照原版量过：表格行高 44px、表头 32px、单元格左右内边距 8px、状态色条 4×32px、进度条 96×2px、徽章 16px 高 / 10px 字、主按钮 32px 高 / `5px 12px` 内边距。

对不齐的部分是**组件行为**（Fluent 的 Dialog 焦点陷阱、Tooltip、MessageBar 动效、Switch 动画），这部分是手写近似。



1. **作业列表 `/`**：SCR 番号、案件名、当前阶段、`已完成阶段/总阶段` 进度、状态色条；右上「新建作业」打开原生 `<dialog>` 弹窗，提交后自动实例化五个阶段。
2. **作业详情 `/jobs/{id}`**：顶部阶段轴（当前阶段高亮、被删阶段不显示），下方所选阶段的节点链；可在任意位置插入节点、追加节点、删除节点（只影响本作业）。
3. **节点工作区 `/jobs/{id}/nodes/{nodeId}`**：顶部列出上游产物与依赖是否就绪；左侧逐个 skill 的产物可编辑 / 重新生成 / 保存；右侧「提交人工确认 → 通过 / 驳回」，通过后产物锁定并推进下游。

## 路由

| 方法 | 路径 | 作用 |
| --- | --- | --- |
| GET | `/` | 作业列表 |
| GET | `/jobs/{id}?stage=` | 作业详情（阶段轴 + 节点链） |
| GET | `/jobs/{id}/nodes/{nodeId}` | 节点工作区 |
| POST | `/jobs` | 新建作业 |
| POST | `/jobs/{id}/stages/{stageId}/delete` | 删除阶段 |
| POST | `/jobs/{id}/stages/{stageId}/nodes` | 新增节点（插入 / 追加，带 skill 勾选） |
| POST | `/jobs/{id}/nodes/{nodeId}/delete` | 删除节点 |
| POST | `/jobs/{id}/nodes/{nodeId}/skills/{skillId}/save` | 保存产物草稿 |
| POST | `/jobs/{id}/nodes/{nodeId}/skills/{skillId}/run` | 入队一次生成任务（带 `X-Requested-With: fetch` 时返回 JSON） |
| GET | `/jobs/{id}/nodes/{nodeId}/skills/{skillId}/run-status` | 轮询最近一次生成任务的状态（JSON） |
| POST | `/jobs/{id}/nodes/{nodeId}/submit` | 提交人工确认 |
| POST | `/jobs/{id}/nodes/{nodeId}/approve` | 人工通过并推进 |
| POST | `/jobs/{id}/nodes/{nodeId}/reject` | 驳回修改 |
| GET | `/theme/{light|dark}?back=` | 切换主题 |

所有写操作都是「POST → 303 重定向 → GET 展示」，提示信息走 session flash。

### 为什么「运行 skill」是异步的

`php -S` 是单进程：一个请求在等模型时，整站都会冻住几十秒。所以点「运行 skill」只做两件事——往 `ai_tasks` 插一行 `pending`，再用 `proc_open` 拉起一个独立的 PHP CLI 进程（`scripts/run-task.php`）去调模型。请求本身几百毫秒就返回，页面靠 `run-status` 轮询进度。

交互上不用模态遮罩：点下去后编辑框直接收起，原位换成「xxx 正在生成中…」面板 + 进度条 + 阶段文案；完成后原地展开一张结果卡片（产物名、字数、用时、产物写到了哪个编辑框），给「查看并编辑 / 重新生成」两个出口，全程不刷新页面。

- 进度条是**前快后慢的假进度**，封顶 84%，真结果回来才补到 100%——避免「一直 0% 干等」和「一瞬间跳完」两种糟糕观感。
- 提交实测 426 ms 返回；生成期间访问首页 53 ms、其它节点页 15 ms，不再阻塞。
- 生成中刷新页面会接着显示进度并继续轮询，不用怕手滑。
- 同一节点 + skill 只会有一条未完成任务，重复点击复用同一条，不会重复烧 token。
- `running` 超过 10 分钟没有回写会被 `Tasks::reap()` 标记为失败，可以重试。
- 进程日志在 `data/tasks.log`（已 gitignore）。

## 阶段与节点

| 阶段 | 预置节点（按顺序） | 数量 | skill |
| --- | --- | --- | --- |
| PN 事前調査 | 模型报告 check → DD 素材 check → interface 报告做成 → PN 报告书做成 | 4 | 4 个，已绑定 |
| FD 基本設計 | IF 式样书 → 机能设计书 → CTD case 检查 | 3 | 未绑定 |
| DD 詳細設計 | 详细设计书 → UTD | 2 | 未绑定 |
| CT 結合試験 | CT log check → CT log review | 2 | 未绑定 |
| UT 単体試験 | UT log check → UT log review | 2 | 未绑定 |

现在库里只有 PN 的 4 个 skill，对应内容都是已经确认过的作业规则。FD / DD / CT / UT 的 9 个节点只定了名称和顺序，skill 留空等真实规范——**没有绑定 skill 的节点不生成占位内容**，直接人工确认就能推进，不会卡住流程；规范到位后在「追加节点」里把 skill 挂上即可。

PN 前三个节点吃的是外部素材——模型工具导出的 HTML 报告、两份 DD 素材、deladd 文件；第 4 个节点才汇总成 PN 报告书。三个检查没做完，报告书就没有依据，所以顺序不能调。

## 业务规则落地方式

- **五个阶段固定**：`stage_templates` 只有 PN、FD、DD、CT、UT 五条；新建作业时全部实例化到 `job_stages`，没有插入阶段的入口。
- **阶段可删**：删的是本作业的 `job_stages` 行（级联删节点与产物），模板不受影响；轴只渲染剩余阶段，至少保留一个阶段。
- **节点模板 + 作业内自定义**：新建作业按 `node_templates` + `template_node_skills` 复制节点与 skill 绑定；插入 / 追加的节点写入 `nodes`（`source='custom'`），创建时可勾选 skill。
- **skill 1..N**：`node_skills` 保存顺序绑定，一个节点可挂多个 skill，按 `seq` 依次展示与生成。
- **人工确认门禁**：`nodes.status` 为 未开始 / 进行中 / 待确认 / 完成；所有已绑定 skill 都有产物才允许提交或通过；通过后产物置 `confirmed`、下一个节点启动；阶段内最后一个节点通过时阶段完成并自动推进（最后一阶段通过后作业变已完成）。
- **上游产物**：节点工作区按「更早阶段或同阶段更早节点」汇总产物，并用 skill 的 `requires` 标注依赖是否就绪（未就绪只提示，不阻塞初稿生成）。

## 目录结构

```
public/
  index.php              前端控制器：路由 + 各动作的处理
  router.php             PHP 内置服务器的路由脚本（静态文件直出）
  assets/tokens.css      Fluent Teams 主题 token（自动导出，勿手改）
  assets/app.css         样式（语义变量 → token 映射）
app/
  bootstrap.php          自动加载、时区、session
  helpers.php            环境变量、转义、flash、渲染、状态色等
  Database.php           PDO 单例、建表、事务包装
  schema.sql             九张表 + 索引
  Seed.php               五阶段 / skill / 节点模板 / 示例 SCR
  Repo.php               阶段实例化、作业状态重算
  Queries.php            列表、详情、节点工作区查询
  Workflow.php           新建 / 增删节点与阶段 / 产物生成与保存 / 确认推进 / 后台任务执行
  Tasks.php              生成任务队列：入队、领任务、回写状态、拉起独立 CLI 进程
  Ai.php                 OpenAI 兼容适配 + mock 模式
views/
  layout.php             全局壳（头部、主题切换、flash）
  jobs/index.php         作业列表
  jobs/show.php          阶段轴 + 节点链
  nodes/show.php         节点工作区
  partials/node-form.php 新增节点表单
data/app.db              SQLite（首次访问自动创建）
scripts/reset-db.php     重置数据库
scripts/run-task.php     后台生成任务的 CLI 入口（由 Tasks 拉起）
```

## 重置数据库

```bat
php -c php.ini scripts/reset-db.php
```

删掉 `data/app.db`（含 `-wal` / `-shm`），下次打开页面自动重建并写种子数据。

## 与 Next.js 版的差异

- 交互从 React 客户端组件换成服务端渲染 + 表单 POST，没有前端路由，页面整页刷新。
- 「新建作业」用原生 `<dialog>` + `showModal()`：遮罩、焦点陷阱、Esc 关闭、层级都由浏览器负责，样式按 Fluent DialogSurface（8px 圆角、`shadow64`、600px 宽、24px 内边距、150ms 进场动画）复刻；页面里那段 8 行脚本只做 `showModal()/close()` 的开关。
- 「新增节点」仍是页内 `<details>` 折叠表单；删除类操作改用浏览器 `confirm()`。
- 没有 TypeScript 类型，字段形状由 `Queries` 返回的数组约定。
- 业务逻辑、表结构、种子数据、状态机与原版保持一致，包括原版的两处已知行为：上游产物不区分 draft / confirmed 都会流到下游；`approve` 不强制节点先处于「待确认」。

## 已知边界

- 阶段模板与 skill 仍由种子数据提供，没有可视化模板管理界面。
- 单用户本地场景，无账号 / 权限 / CSRF 令牌；作业删除未开放。
- 模型调用为非流式；生成走后台 CLI 进程，web 请求不再等待，但单个任务仍是同步调用、没有流式输出。
- 后台进程是「拉起即走」，没有守护与重试；进程被系统杀掉时靠 `Tasks::reap()` 的 10 分钟超时兜底。
- 上 nginx / IIS 时 `proc_open` 需要 PHP 有执行外部程序的权限（`disable_functions` 里不能含 `proc_open`）。
