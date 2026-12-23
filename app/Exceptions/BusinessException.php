<?php

namespace App\Exceptions;

use RuntimeException;

/** Vi phạm quy tắc nghiệp vụ. Nội dung viết cho người dùng đọc và được hiện thẳng lên màn hình. */
class BusinessException extends RuntimeException {}
