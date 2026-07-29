# 可重复构建

要求：Python 3.10 或以上，不需要联网安装依赖。

```bash
python3 tools/build-release.py \
  --source ./jiuliu-open-theme \
  --output ./jiuliu-open-theme-0.10.0.zip
sha256sum ./jiuliu-open-theme-0.10.0.zip
```

构建器会按路径排序、使用固定 ZIP 时间戳并统一文件权限。相同源码应生成相同 SHA-256。发布前还应运行：

```bash
find ./jiuliu-open-theme -name '*.php' -print0 | xargs -0 -n1 php -l
node --check ./jiuliu-open-theme/assets/js/main.js
node --check ./jiuliu-open-theme/assets/js/ui2.js
php ./jiuliu-open-theme/tests/contracts.php
php ./jiuliu-open-theme/tests/ui-contracts.php
php ./jiuliu-open-theme/tests/load-theme.php
```
