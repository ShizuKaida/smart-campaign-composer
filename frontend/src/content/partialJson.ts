// Reads the JSON Claude is still writing, so the screen can show fields as they are written (D-81). A string value in
// progress is shown as far as it goes; a key or a number in progress is left out until it is complete. The backend's
// `done` event, not this, is the result that counts.

type Container = '{' | '['

/**
 * The value of an incomplete JSON text, or undefined when nothing usable has arrived yet.
 */
export function parsePartialJson(text: string): unknown {
  const stack: Container[] = []
  // Whether the object on top of the stack expects a key next.
  const expectsKey: boolean[] = []
  let inString = false
  let stringIsKey = false
  let escaped = false
  let safeLength = 0
  let safeStack: Container[] = []

  const markSafe = (length: number) => {
    safeLength = length
    safeStack = [...stack]
  }

  for (let i = 0; i < text.length; i++) {
    const char = text[i]

    if (inString) {
      if (escaped) {
        escaped = false
      } else if (char === '\\') {
        escaped = true
      } else if (char === '"') {
        inString = false

        if (!stringIsKey) {
          markSafe(i + 1)
        }
      }

      continue
    }

    switch (char) {
      case '"':
        inString = true
        stringIsKey = stack[stack.length - 1] === '{' && expectsKey[expectsKey.length - 1] === true
        break
      case '{':
      case '[':
        stack.push(char)
        expectsKey.push(char === '{')
        markSafe(i + 1)
        break
      case '}':
      case ']':
        stack.pop()
        expectsKey.pop()
        markSafe(i + 1)
        break
      case ':':
        if (expectsKey.length > 0) {
          expectsKey[expectsKey.length - 1] = false
        }
        break
      case ',':
        // The value before the comma is complete, whatever its type.
        markSafe(i)

        if (expectsKey.length > 0) {
          expectsKey[expectsKey.length - 1] = stack[stack.length - 1] === '{'
        }
        break
    }
  }

  let completed: string

  if (inString && !stringIsKey) {
    const value = text.replace(escaped ? /\\$/ : /\\u[0-9a-fA-F]{0,3}$/, '')
    completed = value + '"' + close(stack)
  } else {
    completed = text.slice(0, safeLength) + close(safeStack)
  }

  if (completed.trim() === '') {
    return undefined
  }

  try {
    return JSON.parse(completed)
  } catch {
    return undefined
  }
}

function close(stack: Container[]): string {
  return [...stack]
    .reverse()
    .map((container) => (container === '{' ? '}' : ']'))
    .join('')
}
